<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Account lock: after MAX failed sign-ins in a row (from any IP) the account is locked, even the right password is
 * refused. The user gets an e-mail with an unlock link (valid HOURS hours, only its SHA-256 is stored); when it runs
 * out, the next sign-in attempt sends a new one. An administrator can unlock in Users, and a new sign-in link from
 * an administrator unlocks too. Unlocking does not sign in: the password is still needed.
 */
final class AccountLock
{
    public const MAX = 5;
    public const HOURS = 24;

    /** A failed password for an existing account. @return bool true when the account is (now) locked */
    public static function fail(array $user): bool
    {
        $db = Database::connection();
        $db->prepare('UPDATE users SET failed_logins = failed_logins + 1 WHERE id = ?')->execute([$user['id']]);
        if ((int) $user['failed_logins'] + 1 < self::MAX) {
            return false;
        }
        $db->prepare('UPDATE users SET locked_at = COALESCE(locked_at, UTC_TIMESTAMP()) WHERE id = ?')->execute([$user['id']]);
        self::sendLink($user);
        return true;
    }

    /** A sign-in attempt on a locked account: a new unlock link when the last one has run out. */
    public static function attemptWhileLocked(array $user): void
    {
        if ($user['unlock_expires_at'] === null || strtotime($user['unlock_expires_at'] . ' UTC') < time()) {
            self::sendLink($user);
        }
    }

    public static function success(int $userId): void
    {
        Database::connection()->prepare('UPDATE users SET failed_logins = 0 WHERE id = ?')->execute([$userId]);
    }

    public static function unlock(int $userId): void
    {
        Database::connection()->prepare('UPDATE users SET failed_logins = 0, locked_at = NULL, unlock_token_hash = NULL, unlock_expires_at = NULL WHERE id = ?')
            ->execute([$userId]);
    }

    /** Unlock with the e-mailed token. @return bool */
    public static function unlockWithToken(string $token): bool
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return false;
        }
        $s = Database::connection()->prepare('SELECT id FROM users WHERE unlock_token_hash = ? AND unlock_expires_at > UTC_TIMESTAMP() AND locked_at IS NOT NULL');
        $s->execute([hash('sha256', $token)]);
        $id = $s->fetchColumn();
        if (!$id) {
            return false;
        }
        self::unlock((int) $id);
        return true;
    }

    private static function sendLink(array $user): void
    {
        $token = bin2hex(random_bytes(32));
        $expires = gmdate('Y-m-d H:i:s', time() + self::HOURS * 3600);
        Database::connection()->prepare('UPDATE users SET unlock_token_hash = ?, unlock_expires_at = ? WHERE id = ?')
            ->execute([hash('sha256', $token), $expires, $user['id']]);
        $site = (string) Settings::get('site_name');
        $hello = trim((string) ($user['name'] ?? '')) !== '' ? 'Pozdravljeni, ' . trim((string) $user['name']) . '!' : 'Pozdravljeni!';
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'neznan';
        $body = "{$hello}\n\n"
            . "Vaš uporabniški račun za urejanje spletne strani {$site} ({$user['email']}) je zaklenjen, ker je bilo geslo " . self::MAX . "-krat zapored vneseno napačno "
            . "(zadnji poskus z IP naslova {$ip}). Dokler je zaklenjen, prijava ni mogoča niti s pravilnim geslom.\n\n"
            . "Račun odklenete s to povezavo:\n" . self::url($token) . "\n\n"
            . 'Povezava velja ' . self::HOURS . ' ur (do ' . Format::date($expires, true) . '). Odklep vas ne prijavi: nato se prijavite z geslom kot običajno.' . "\n\n"
            . "Če se niste poskušali prijaviti vi, nekdo ugiba vaše geslo. Po odklepu si v razdelku »My account« nastavite novo, močnejše geslo. "
            . "Povezave ne posredujte nikomur.";
        try {
            Mailer::send([(string) $user['email']], "Račun je zaklenjen | {$site}", $body);
        } catch (\Throwable) {
            // the lock stays; an administrator can unlock in Users
        }
    }

    private static function url(string $token): string
    {
        return preg_replace('#/link\?t=.*$#', '/unlock?t=' . $token, LoginLinks::url('x')) ?? '';
    }
}
