<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Session;
use App\Core\Settings;

/**
 * Password for testing sections (categories.is_testing, e.g. /test): one password for all of them, Settings → General.
 * After the right password a signed cookie opens the sections for DAYS days; changing the password closes them again.
 * No password set (or unreadable) = closed for everyone but signed-in admin users, never open.
 */
final class TestingAccess
{
    public const COOKIE = 'inc_testing';
    public const FIELD = 'testing_password';
    private const DAYS = 30;
    private const MAX_FAILS = 10;      // per IP in WINDOW minutes
    private const WINDOW = 15;
    private const LOG_AS = 'testing-section'; // login_attempts.email

    public static function password(): string
    {
        return Crypto::decrypt((string) Settings::get('testing_password'));
    }

    public static function granted(): bool
    {
        $pw = self::password();
        $cookie = $_COOKIE[self::COOKIE] ?? null;
        if ($pw !== '' && is_string($cookie) && hash_equals(self::token($pw), $cookie)) {
            return true;
        }
        if (empty($_COOKIE['inc_admin'])) {
            return false; // no admin session: don't start one for every visitor
        }
        Session::start();
        return Auth::check();
    }

    /** Try a password. @return string|null error for the visitor, null = open (cookie sent) */
    public static function attempt(string $input): ?string
    {
        $pw = self::password();
        if ($pw === '') {
            return 'Dostop trenutno ni omogočen.';
        }
        $db = Database::connection();
        $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $q = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND success = 0 AND attempted_at > (NOW() - INTERVAL ' . self::WINDOW . ' MINUTE)');
        $q->execute([self::LOG_AS, $ip]);
        if ((int) $q->fetchColumn() >= self::MAX_FAILS) {
            return 'Preveč napačnih poskusov. Poskusite znova čez ' . self::WINDOW . ' minut.';
        }
        $ok = hash_equals(hash('sha256', $pw), hash('sha256', trim($input)));
        $db->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)')->execute([self::LOG_AS, $ip, (int) $ok]);
        if (!$ok) {
            return 'Geslo ni pravilno.';
        }
        setcookie(self::COOKIE, self::token($pw), [
            'expires' => time() + self::DAYS * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        ]);
        return null;
    }

    private static function token(string $pw): string
    {
        return Crypto::sign('testing-access|' . $pw);
    }
}
