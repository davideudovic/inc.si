<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sign-in links for the admin (Users → invite, or reset by another administrator).
 *
 * A link works for 3 days and may be used several times. Whoever signs in with it can use the admin as usual, but
 * must choose a password before the link runs out: after that the session ends and only a new link from an
 * administrator helps. There is no self-service "forgot password" by e-mail. Only the SHA-256 of the token is stored.
 */
final class LoginLinks
{
    public const DAYS = 3;

    /** New link for a user; any open link of theirs is closed. @return array{0: string, 1: string} [token, expires_at UTC] */
    public static function create(int $userId, string $purpose, ?int $createdBy): array
    {
        self::closeForUser($userId, 'replaced by a new link');
        $token = bin2hex(random_bytes(32));
        $expires = gmdate('Y-m-d H:i:s', time() + self::DAYS * 86400);
        Database::connection()->prepare('INSERT INTO user_login_links (user_id, token_hash, purpose, expires_at, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, hash('sha256', $token), $purpose === 'reset' ? 'reset' : 'invite', $expires, $createdBy]);
        return [$token, $expires];
    }

    public static function closeForUser(int $userId, string $reason): void
    {
        Database::connection()->prepare('UPDATE user_login_links SET closed_at = UTC_TIMESTAMP(), closed_reason = ? WHERE user_id = ? AND closed_at IS NULL')
            ->execute([mb_substr($reason, 0, 60), $userId]);
    }

    /** The open, unexpired link of a user (for the admin and the "set your password" notice), or null. */
    public static function open(int $userId): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM user_login_links WHERE user_id = ? AND closed_at IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1');
        $s->execute([$userId]);
        return $s->fetch() ?: null;
    }

    /** Last link of a user, open or not (status on the user's page). */
    public static function latest(int $userId): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM user_login_links WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $s->execute([$userId]);
        return $s->fetch() ?: null;
    }

    /** Sign in with a token. @return string|null error message, or null when signed in */
    public static function signIn(string $token, string $ip): ?string
    {
        $db = Database::connection();
        $fail = 'This sign-in link is not valid any more (it expired after ' . self::DAYS . ' days, was replaced, or the password was already set). Ask an administrator for a new link.';
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return $fail;
        }
        $s = $db->prepare("SELECT l.*, u.email, u.session_version FROM user_login_links l JOIN users u ON u.id = l.user_id
                           WHERE l.token_hash = ? AND l.closed_at IS NULL AND l.expires_at > UTC_TIMESTAMP() AND u.is_active = 1 AND u.role <> 'author'");
        $s->execute([hash('sha256', $token)]);
        $l = $s->fetch();
        $db->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)')->execute([$l['email'] ?? 'login-link', $ip, $l ? 1 : 0]);
        if (!$l) {
            return $fail;
        }
        $db->prepare('UPDATE user_login_links SET uses = uses + 1, last_used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$l['id']]);
        $db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$l['user_id']]);
        Session::regenerate();
        Session::set('user_id', (int) $l['user_id']);
        Session::set('session_version', (int) $l['session_version']);
        Session::set('auth_at', time());
        Session::set('login_link_id', (int) $l['id']);
        Session::forget('_csrf');
        return null;
    }

    /** E-mail the link. @return array{0: bool, 1: string} */
    public static function send(array $user, string $token, string $purpose, string $expiresUtc, string $byName): array
    {
        $url = self::url($token);
        $until = Format::date($expiresUtc, true);
        $site = (string) Settings::get('site_name');
        $hello = trim((string) ($user['name'] ?? '')) !== '' ? 'Pozdravljeni, ' . trim((string) $user['name']) . '!' : 'Pozdravljeni!';
        [$subject, $intro] = $purpose === 'reset'
            ? ["Nova povezava za prijavo | {$site}", "{$byName} vam je ponastavil(a) geslo za urejanje spletne strani {$site}. Staro geslo ne velja več."]
            : ["Vabilo za urejanje spletne strani {$site}", "{$byName} vas vabi k urejanju spletne strani {$site}. Vaš uporabniški račun: {$user['email']}."];
        $body = "{$hello}\n\n{$intro}\n\n"
            . "Prijavite se s to povezavo:\n{$url}\n\n"
            . 'Povezava velja ' . self::DAYS . " dni (do {$until}) in jo lahko v tem času uporabite večkrat. "
            . "Po prijavi si v razdelku »My account« nastavite geslo; ko povezava poteče, se boste lahko prijavili samo še z geslom.\n\n"
            . "Povezave ne posredujte nikomur: kdor jo ima, se lahko prijavi kot vi. Če gesla pozneje ne boste vedeli, prosite administratorja za novo povezavo.\n\n"
            . "Če tega sporočila niste pričakovali, ga lahko izbrišete.";
        return Mailer::send([(string) $user['email']], $subject, $body);
    }

    public static function url(string $token): string
    {
        $base = rtrim((string) Settings::get('site_url'), '/');
        if ($base === '' || Config::get('app.debug')) {
            $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        return $base . Config::get('app.admin_path') . '/link?t=' . $token;
    }
}
