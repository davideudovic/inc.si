<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Encrypts secrets stored in the database (e.g. SMTP password) with libsodium.
 * Key: env APP_KEY (base64, 32 bytes) or storage/app.key (created on first use, never committed).
 */
final class Crypto
{
    private static function key(): string
    {
        $env = getenv('APP_KEY');
        if ($env !== false && $env !== '') {
            $k = base64_decode($env, true);
            if ($k !== false && strlen($k) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $k;
            }
        }
        $file = BASE_PATH . '/storage/app.key';
        if (!is_file($file)) {
            file_put_contents($file, base64_encode(sodium_crypto_secretbox_keygen()));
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
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'enc:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $stored): string
    {
        if (!str_starts_with($stored, 'enc:')) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, 4), true) ?: '';
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        return $plain === false ? '' : $plain;
    }
}
