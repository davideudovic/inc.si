<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    public const OK = 'ok';
    public const INVALID = 'invalid';
    public const LOCKED = 'locked';
    public const ACCOUNT_LOCKED = 'account_locked';

    public static function attempt(string $email, string $password, string $ip): string
    {
        $db = Database::connection();
        $email = mb_strtolower(trim($email));

        if (self::isLockedOut($email, $ip)) {
            return self::LOCKED;
        }

        $stmt = $db->prepare('SELECT id, email, name, password_hash, is_active, session_version, role, failed_logins, locked_at, unlock_expires_at FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        $canSignIn = $user && (int) $user['is_active'] === 1 && $user['role'] !== 'author';

        // Verify against a dummy hash when the user doesn't exist, so timing doesn't reveal valid emails.
        $hash = $user['password_hash'] ?? '$2y$12$KGcuIxp3tjvdU8vOCnyhyuZjYyqqUGDlzyaHCmV23AKn46BYQ.weK';
        // Authors are profile-only: they never sign in (their password_hash is '').
        $valid = password_verify($password, $hash) && $canSignIn;
        $locked = $canSignIn && $user['locked_at'] !== null;

        $db->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)')
           ->execute([$email, $ip, $valid && !$locked ? 1 : 0]);

        if ($locked) {
            AccountLock::attemptWhileLocked($user);
            return self::ACCOUNT_LOCKED;
        }
        if (!$valid) {
            if ($canSignIn) {
                return AccountLock::fail($user) ? self::ACCOUNT_LOCKED : self::INVALID;
            }
            // unknown e-mail: answer the same way as for a real account, so the message does not reveal which addresses exist
            return self::failedRecently($email) >= AccountLock::MAX ? self::ACCOUNT_LOCKED : self::INVALID;
        }
        AccountLock::success((int) $user['id']);

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
               ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        $db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        Session::set('session_version', (int) $user['session_version']);
        Session::set('auth_at', time());
        Session::forget('_csrf');
        return self::OK;
    }

    private static function failedRecently(string $email): int
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND success = 0 AND attempted_at > (NOW() - INTERVAL 1 DAY)');
        $s->execute([$email]);
        return (int) $s->fetchColumn();
    }

    private static function isLockedOut(string $email, string $ip): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = ? AND ip = ? AND success = 0
               AND attempted_at > (NOW() - INTERVAL ? SECOND)
               AND attempted_at > COALESCE(
                   (SELECT MAX(attempted_at) FROM login_attempts WHERE email = ? AND ip = ? AND success = 1),
                   "1970-01-01")'
        );
        $stmt->execute([$email, $ip, (int) Config::get('auth.lockout_window'), $email, $ip]);
        return (int) $stmt->fetchColumn() >= (int) Config::get('auth.max_attempts');
    }

    public static function user(): ?array
    {
        static $cache = null;
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        if (time() - (int) Session::get('auth_at', 0) > (int) Config::get('auth.session_lifetime')) {
            self::logout();
            return null;
        }
        if ($cache === null) {
            $stmt = Database::connection()->prepare(
                "SELECT id, email, name, role, session_version, needs_password FROM users WHERE id = ? AND is_active = 1 AND role <> 'author' LIMIT 1"
            );
            $stmt->execute([$id]);
            $cache = $stmt->fetch() ?: null;
            // Signed out elsewhere ("Sign out other devices" or a password change on another device).
            $sv = Session::get('session_version');
            if ($cache && $sv !== null && (int) $sv !== (int) $cache['session_version']) {
                self::logout();
                return $cache = null;
            }
            if ($cache && $sv === null) {
                Session::set('session_version', (int) $cache['session_version']); // sessions from before this feature
            }
            // Signed in with an e-mailed link: allowed while the link is open (3 days) or once a password is set.
            if ($cache && Session::get('login_link_id')) {
                if (!(int) $cache['needs_password']) {
                    Session::forget('login_link_id');
                } elseif (!self::linkOpen((int) Session::get('login_link_id'), (int) $cache['id'])) {
                    self::logout();
                    Session::start();
                    Session::flash('error', 'Your sign-in link has expired and no password was set. Ask an administrator for a new link.');
                    return $cache = null;
                }
            }
        }
        if ($cache) {
            Session::set('auth_at', time()); // sliding expiry
        }
        return $cache;
    }

    /**
     * Seconds left before the idle session expires, WITHOUT extending it (for the session-timeout UI).
     * 0 = signed out / expired.
     */
    public static function remaining(): int
    {
        if (!Session::get('user_id')) {
            return 0;
        }
        return max(0, (int) Config::get('auth.session_lifetime') - (time() - (int) Session::get('auth_at', 0)));
    }

    /** Invalidate every other session of this user; the current one stays signed in. */
    public static function signOutOtherSessions(int $userId): void
    {
        $db = Database::connection();
        $db->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$userId]);
        $s = $db->prepare('SELECT session_version FROM users WHERE id = ?');
        $s->execute([$userId]);
        Session::regenerate();
        Session::set('session_version', (int) $s->fetchColumn());
    }

    private static function linkOpen(int $linkId, int $userId): bool
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM user_login_links WHERE id = ? AND user_id = ? AND closed_at IS NULL AND expires_at > UTC_TIMESTAMP()');
        $s->execute([$linkId, $userId]);
        return (int) $s->fetchColumn() > 0;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function logout(): void
    {
        Session::destroy();
    }
}
