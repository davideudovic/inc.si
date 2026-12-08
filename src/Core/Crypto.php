<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Encrypts secrets stored in the database (e.g. SMTP password).
 * libsodium when the extension is loaded ("enc:"), otherwise OpenSSL AES-256-GCM ("enc2:"); both read back either way
 * where the extension exists. Key: env APP_KEY (base64, 32 bytes) or storage/app.key (created on first use, never committed).
 */
final class Crypto
{
    private const KEY_BYTES = 32;

    private static function key(): string
    {
        $env = getenv('APP_KEY');
        if ($env !== false && $env !== '') {
            $k = base64_decode($env, true);
            if ($k !== false && strlen($k) === self::KEY_BYTES) {
                return $k;
            }
        }
        $file = BASE_PATH . '/storage/app.key';
        if (!is_file($file)) {
            file_put_contents($file, base64_encode(random_bytes(self::KEY_BYTES)));
            chmod($file, 0600);
        }
        return (string) base64_decode(trim((string) file_get_contents($file)), true);
    }

    /** HMAC signature (form tokens etc.). */
    public static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, self::key());
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return 'enc:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed (no sodium, OpenSSL AES-256-GCM unavailable).');
        }
        return 'enc2:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $stored): string
    {
        if (str_starts_with($stored, 'enc2:')) {
            $raw = base64_decode(substr($stored, 5), true) ?: '';
            if (strlen($raw) < 29) {
                return '';
            }
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
            return $plain === false ? '' : $plain;
        }
        if (!str_starts_with($stored, 'enc:')) {
            return $stored;
        }
        if (!function_exists('sodium_crypto_secretbox_open')) {
            return ''; // saved on a server with sodium; enter the secret again here
        }
        $raw = base64_decode(substr($stored, 4), true) ?: '';
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        return $plain === false ? '' : $plain;
    }
}
