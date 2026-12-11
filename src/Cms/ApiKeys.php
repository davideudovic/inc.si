<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;

/**
 * Access keys for AI assistants (Admin → API). A key pair = public id (inc_pk_…) + secret (inc_sk_…).
 * The assistant sends `Authorization: Bearer <public id>.<secret>` (or X-Api-Key + X-Api-Secret).
 * Only the SHA-256 of the secret is stored; the secret is shown once when the key is created.
 * New keys work for 1 hour; an administrator can extend by an hour or make the key permanent (extra confirmation).
 */
final class ApiKeys
{
    public const TRIAL_MINUTES = 60;

    /** Permission columns and their defaults for a new key (safe for an outside author). */
    public const DEFAULTS = ['can_publish' => 0, 'author_id' => null, 'can_create' => 1, 'edit_scope' => 'own', 'categories' => '',
                             'can_automations' => 0, 'review_live' => 1, 'lock_seo' => 1, 'notify_admins' => 0, 'daily_limit' => null];
    public const EDIT_SCOPES = ['none' => 'Nothing (not even its own drafts)', 'own' => 'Only what this key created',
                                'author' => 'Only content of the fixed author', 'all' => 'All content'];

    /** @return array{0:int,1:string,2:string} [id, public id, secret] */
    public static function create(string $name, array $perms, ?int $createdBy): array
    {
        $perms = self::cleanPerms($perms);
        $public = 'inc_pk_' . bin2hex(random_bytes(8));
        $secret = 'inc_sk_' . bin2hex(random_bytes(24));
        $cols = array_keys($perms);
        Database::connection()->prepare(
            'INSERT INTO api_keys (name, public_id, secret_hash, secret_hint, ' . implode(', ', $cols) . ', expires_at, created_by)
             VALUES (?, ?, ?, ?, ' . implode(', ', array_fill(0, count($cols), '?')) . ', UTC_TIMESTAMP() + INTERVAL ' . self::TRIAL_MINUTES . ' MINUTE, ?)'
        )->execute([mb_substr($name, 0, 120), $public, hash('sha256', $secret), substr($secret, -4), ...array_values($perms), $createdBy]);
        return [(int) Database::connection()->lastInsertId(), $public, $secret];
    }

    public static function savePerms(int $id, array $perms): void
    {
        $perms = self::cleanPerms($perms);
        Database::connection()->prepare('UPDATE api_keys SET ' . implode(', ', array_map(fn($c) => "{$c} = ?", array_keys($perms))) . ' WHERE id = ?')
            ->execute([...array_values($perms), $id]);
    }

    /** Validated permission columns from form input (or a key row). */
    public static function cleanPerms(array $in): array
    {
        $p = [];
        foreach (self::DEFAULTS as $k => $def) {
            $p[$k] = array_key_exists($k, $in) ? $in[$k] : $def;
        }
        foreach (['can_publish', 'can_create', 'can_automations', 'review_live', 'lock_seo', 'notify_admins'] as $k) {
            $p[$k] = (int) (bool) $p[$k];
        }
        $p['author_id'] = (int) $p['author_id'] ?: null;
        if ($p['author_id']) {
            $q = Database::connection()->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
            $q->execute([$p['author_id']]);
            $p['author_id'] = $q->fetchColumn() ? $p['author_id'] : null;
        }
        $p['edit_scope'] = array_key_exists((string) $p['edit_scope'], self::EDIT_SCOPES) ? (string) $p['edit_scope'] : 'own';
        if ($p['edit_scope'] === 'author' && !$p['author_id']) {
            $p['edit_scope'] = 'own'; // "the fixed author" needs one
        }
        $cats = is_array($p['categories']) ? $p['categories'] : explode(',', (string) $p['categories']);
        $cats = array_values(array_intersect(ApiGuide::CATEGORY_SLUGS, array_map('trim', $cats)));
        $p['categories'] = count($cats) === count(ApiGuide::CATEGORY_SLUGS) ? '' : implode(',', $cats);
        $p['daily_limit'] = (int) $p['daily_limit'] > 0 ? min(1000, (int) $p['daily_limit']) : null;
        return $p;
    }

    /** Category slugs the key may work in. */
    public static function categories(array $k): array
    {
        return ($k['categories'] ?? '') === '' ? ApiGuide::CATEGORY_SLUGS : array_values(array_filter(explode(',', (string) $k['categories'])));
    }

    /** May this key change this existing item (ignoring publish/approval rules)? */
    public static function mayEdit(array $k, array $item, ?string $categorySlug): bool
    {
        if (!$categorySlug || !in_array($categorySlug, self::categories($k), true)) {
            return false;
        }
        return match ($k['edit_scope'] ?? 'own') {
            'all' => true,
            'author' => $k['author_id'] && (int) $item['author_id'] === (int) $k['author_id'],
            'own' => (int) ($item['created_by_key_id'] ?? 0) === (int) $k['id'],
            default => false,
        };
    }

    /** New items in the last 24 hours (daily limit). */
    public static function createdToday(int $id): int
    {
        $q = Database::connection()->prepare('SELECT COUNT(*) FROM content WHERE created_by_key_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 24 HOUR');
        $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    /** Plain-English list of what the key may do (admin, API instructions, GET /api/v1). @return list<string> */
    public static function describe(array $k): array
    {
        $author = null;
        if ($k['author_id']) {
            $q = Database::connection()->prepare('SELECT name FROM users WHERE id = ?');
            $q->execute([(int) $k['author_id']]);
            $author = $q->fetchColumn() ?: null;
        }
        $cats = self::categories($k);
        return array_values(array_filter([
            $author ? "Author: always {$author} (fixed)" : 'Author: chosen for each publication',
            $k['can_create'] ? 'May create new content' . ($k['daily_limit'] ? " (at most {$k['daily_limit']} per 24 hours)" : '') : 'May not create new content',
            'May edit: ' . mb_strtolower(self::EDIT_SCOPES[$k['edit_scope']] ?? 'nothing'),
            'Sections: ' . (count($cats) === count(ApiGuide::CATEGORY_SLUGS) ? 'all' : implode(', ', $cats)),
            $k['can_publish'] ? 'May publish' : 'Drafts only (a person publishes)',
            $k['review_live'] ? 'Changes to published content wait for approval' : null,
            $k['lock_seo'] ? 'URL of existing content locked' : null,
            $k['can_automations'] ? 'May edit e-mail automations and read forms' : 'No access to forms and e-mail automations',
            $k['notify_admins'] ? 'Administrators get an e-mail on every change' : null,
        ]));
    }

    public static function find(int $id): ?array
    {
        $q = Database::connection()->prepare('SELECT * FROM api_keys WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    /** @return array{0: ?array, 1: ?string} [key row, error] from the request headers */
    public static function fromRequest(): array
    {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        $public = $secret = '';
        if (preg_match('/^Bearer\s+(inc_pk_[a-f0-9]{16})[.:](inc_sk_[a-f0-9]{48})$/', trim($auth), $m)) {
            [, $public, $secret] = $m;
        } elseif (isset($_SERVER['HTTP_X_API_KEY'], $_SERVER['HTTP_X_API_SECRET'])) {
            [$public, $secret] = [trim((string) $_SERVER['HTTP_X_API_KEY']), trim((string) $_SERVER['HTTP_X_API_SECRET'])];
        }
        if ($public === '' || $secret === '') {
            return [null, 'Missing key. Send "Authorization: Bearer <public id>.<secret>".'];
        }
        return self::verify($public, $secret);
    }

    /** Check a key given as "<public id>.<secret>" (pasted on the MCP connect page). @return array{0: ?array, 1: ?string} */
    public static function fromString(string $s): array
    {
        if (!preg_match('/^\s*(inc_pk_[a-f0-9]{16})[.:](inc_sk_[a-f0-9]{48})\s*$/', $s, $m)) {
            return [null, 'This is not an inc.si access key. It looks like inc_pk_….inc_sk_….'];
        }
        return self::verify($m[1], $m[2]);
    }

    /** The key, or why it can not be used. @return array{0: ?array, 1: ?string} */
    public static function verify(string $public, string $secret): array
    {
        $q = Database::connection()->prepare('SELECT * FROM api_keys WHERE public_id = ?');
        $q->execute([$public]);
        $key = $q->fetch();
        if (!$key || !hash_equals($key['secret_hash'], hash('sha256', $secret))) {
            return [null, 'Unknown key or wrong secret.'];
        }
        if ($key['revoked_at']) {
            return [null, 'This key was revoked. Ask the site administrator for a new one.'];
        }
        if ($key['expires_at'] && strtotime($key['expires_at'] . ' UTC') <= time()) {
            return [null, 'This key has expired. Ask the site administrator to extend it (Admin → API).'];
        }
        return [$key, null];
    }

    /** Why a key loaded by id can not be used now, or null. */
    public static function unusable(?array $k): ?string
    {
        if (!$k) return 'The access key was deleted.';
        if ($k['revoked_at']) return 'This key was revoked. Ask the site administrator for a new one.';
        if ($k['expires_at'] && strtotime($k['expires_at'] . ' UTC') <= time()) return 'This key has expired. Ask the site administrator to extend it (Admin → API).';
        return null;
    }

    public static function state(array $k): string
    {
        if ($k['revoked_at']) return 'revoked';
        if (!$k['expires_at']) return 'permanent';
        return strtotime($k['expires_at'] . ' UTC') > time() ? 'active' : 'expired';
    }

    public static function touch(int $id): void
    {
        Database::connection()->prepare('UPDATE api_keys SET last_used_at = UTC_TIMESTAMP(), last_ip = ? WHERE id = ?')
            ->execute([mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), $id]);
    }

    /** Extend by an hour from now (or from the current expiry, if that is later). Also revives an expired key. */
    public static function extend(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE api_keys SET expires_at = GREATEST(COALESCE(expires_at, UTC_TIMESTAMP()), UTC_TIMESTAMP()) + INTERVAL ' . self::TRIAL_MINUTES . ' MINUTE
             WHERE id = ? AND revoked_at IS NULL AND expires_at IS NOT NULL'
        )->execute([$id]);
    }

    public static function makePermanent(int $id): void
    {
        Database::connection()->prepare('UPDATE api_keys SET expires_at = NULL WHERE id = ? AND revoked_at IS NULL')->execute([$id]);
    }

    /** Permanent → back to one hour from now. */
    public static function limit(int $id): void
    {
        Database::connection()->prepare('UPDATE api_keys SET expires_at = UTC_TIMESTAMP() + INTERVAL ' . self::TRIAL_MINUTES . ' MINUTE WHERE id = ? AND revoked_at IS NULL')->execute([$id]);
    }

    public static function revoke(int $id): void
    {
        Database::connection()->prepare('UPDATE api_keys SET revoked_at = UTC_TIMESTAMP() WHERE id = ? AND revoked_at IS NULL')->execute([$id]);
    }

    public static function setPublish(int $id, bool $on): void
    {
        Database::connection()->prepare('UPDATE api_keys SET can_publish = ? WHERE id = ?')->execute([(int) $on, $id]);
    }

    /** Requests in the last minute (rate limit). */
    public static function recentRequests(int $id): int
    {
        $q = Database::connection()->prepare('SELECT COUNT(*) FROM api_log WHERE key_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        $q->execute([$id]);
        return (int) $q->fetchColumn();
    }
}
