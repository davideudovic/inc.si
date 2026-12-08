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

    /** @return array{0:int,1:string,2:string} [id, public id, secret] */
    public static function create(string $name, bool $canPublish, ?int $createdBy): array
    {
        $public = 'inc_pk_' . bin2hex(random_bytes(8));
        $secret = 'inc_sk_' . bin2hex(random_bytes(24));
        Database::connection()->prepare(
            'INSERT INTO api_keys (name, public_id, secret_hash, secret_hint, can_publish, expires_at, created_by)
             VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL ' . self::TRIAL_MINUTES . ' MINUTE, ?)'
        )->execute([mb_substr($name, 0, 120), $public, hash('sha256', $secret), substr($secret, -4), (int) $canPublish, $createdBy]);
        return [(int) Database::connection()->lastInsertId(), $public, $secret];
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
