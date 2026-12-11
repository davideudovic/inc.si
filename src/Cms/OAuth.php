<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;

/**
 * OAuth 2.1 for the MCP connector (/mcp): dynamic client registration, authorization code with PKCE (S256), refresh
 * token rotation. A connection is bound to one API key, chosen on /oauth/authorize; tokens act with that key's
 * permissions and stop working when the key is revoked or expires. Only SHA-256 hashes of codes and tokens are stored.
 */
final class OAuth
{
    public const ACCESS_TTL = 3600;              // 1 hour
    public const REFRESH_TTL = 90 * 86400;       // 90 days (never longer than the key)
    public const CODE_TTL = 600;
    private const REGISTER_PER_HOUR = 30;
    /** Fixed public client for apps that ask for a client ID instead of registering (Grok): redirects only to these hosts. */
    public const STATIC_CLIENTS = ['inc-si-grok' => ['name' => 'Grok', 'hosts' => ['grok.com', 'x.ai']]];

    // ---- clients -----------------------------------------------------------------------

    /** @return array{0: ?array, 1: ?string} [client row, error] */
    public static function register(array $in, string $ip): array
    {
        $uris = array_values(array_filter((array) ($in['redirect_uris'] ?? []), 'is_string'));
        if (!$uris || count($uris) > 10) {
            return [null, 'redirect_uris is required (1-10 URLs).'];
        }
        foreach ($uris as $u) {
            if (!self::validRedirect($u)) {
                return [null, "Invalid redirect URI: {$u} (https only; http only for localhost)."];
            }
        }
        $db = Database::connection();
        $n = $db->prepare('SELECT COUNT(*) FROM oauth_clients WHERE created_ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
        $n->execute([$ip]);
        if ((int) $n->fetchColumn() >= self::REGISTER_PER_HOUR) {
            return [null, 'Too many registrations from this address. Try again later.'];
        }
        $id = 'mcp_' . bin2hex(random_bytes(16));
        $name = mb_substr(trim(strip_tags((string) ($in['client_name'] ?? ''))), 0, 120);
        $db->prepare('INSERT INTO oauth_clients (client_id, name, redirect_uris, created_ip) VALUES (?, ?, ?, ?)')
           ->execute([$id, $name, json_encode($uris, JSON_UNESCAPED_SLASHES), $ip]);
        return [self::client($id), null];
    }

    public static function client(string $clientId): ?array
    {
        if (isset(self::STATIC_CLIENTS[$clientId])) {
            return ['client_id' => $clientId, 'name' => self::STATIC_CLIENTS[$clientId]['name'], 'redirect_uris' => [], 'static_hosts' => self::STATIC_CLIENTS[$clientId]['hosts']];
        }
        $q = Database::connection()->prepare('SELECT * FROM oauth_clients WHERE client_id = ?');
        $q->execute([$clientId]);
        $c = $q->fetch();
        if ($c) {
            $c['redirect_uris'] = json_decode((string) $c['redirect_uris'], true) ?: [];
        }
        return $c ?: null;
    }

    /** Is this return address registered for the client (or, for a fixed client, on one of its hosts)? */
    public static function redirectAllowed(array $c, string $redirect): bool
    {
        if (isset($c['static_hosts'])) {
            $host = (string) parse_url($redirect, PHP_URL_HOST);
            return parse_url($redirect, PHP_URL_SCHEME) === 'https' && !parse_url($redirect, PHP_URL_FRAGMENT)
                && array_filter($c['static_hosts'], fn($h) => $host === $h || str_ends_with($host, ".{$h}")) !== [];
        }
        return in_array($redirect, $c['redirect_uris'], true);
    }

    private static function validRedirect(string $u): bool
    {
        $p = parse_url($u);
        if (!$p || empty($p['host']) || isset($p['fragment'])) {
            return false;
        }
        return ($p['scheme'] ?? '') === 'https'
            || (($p['scheme'] ?? '') === 'http' && in_array($p['host'], ['localhost', '127.0.0.1', '[::1]'], true));
    }

    /** A friendly name for the consent page and the admin list. */
    public static function clientLabel(?array $c, ?string $redirect = null): string
    {
        $host = (string) parse_url($redirect ?? ($c['redirect_uris'][0] ?? ''), PHP_URL_HOST);
        $known = match (true) {
            str_ends_with($host, 'claude.ai') || str_ends_with($host, 'claude.com') || str_ends_with($host, 'anthropic.com') => 'Claude',
            str_ends_with($host, 'chatgpt.com') || str_ends_with($host, 'openai.com') => 'ChatGPT',
            str_ends_with($host, 'grok.com') || str_ends_with($host, 'x.ai') => 'Grok',
            default => null,
        };
        $name = trim((string) ($c['name'] ?? ''));
        return $known ?? ($name !== '' ? "{$name} ({$host})" : ($host ?: 'Unknown app'));
    }

    // ---- authorization code -------------------------------------------------------------

    public static function issueCode(string $clientId, int $keyId, string $redirect, string $challenge): string
    {
        $code = bin2hex(random_bytes(32));
        Database::connection()->prepare('INSERT INTO oauth_codes (code_hash, client_id, api_key_id, redirect_uri, code_challenge, expires_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([hash('sha256', $code), $clientId, $keyId, $redirect, $challenge, gmdate('Y-m-d H:i:s', time() + self::CODE_TTL)]);
        return $code;
    }

    /** @return array{0: ?array, 1: string} [token response, error code] */
    public static function exchangeCode(string $code, string $clientId, string $redirect, string $verifier): array
    {
        $db = Database::connection();
        $q = $db->prepare('SELECT * FROM oauth_codes WHERE code_hash = ?');
        $q->execute([hash('sha256', $code)]);
        $c = $q->fetch();
        if (!$c || $c['used_at'] !== null || strtotime($c['expires_at'] . ' UTC') < time() || $c['client_id'] !== $clientId) {
            if ($c && $c['used_at'] !== null) {
                self::revokeKeyClient((int) $c['api_key_id'], $c['client_id']); // a code used twice: stop that connection
            }
            return [null, 'invalid_grant'];
        }
        $db->prepare('UPDATE oauth_codes SET used_at = UTC_TIMESTAMP() WHERE code_hash = ?')->execute([$c['code_hash']]);
        if ($redirect !== '' && $redirect !== $c['redirect_uri']) {
            return [null, 'invalid_grant'];
        }
        $calc = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if ($verifier === '' || !hash_equals($c['code_challenge'], $calc)) {
            return [null, 'invalid_grant'];
        }
        $key = ApiKeys::find((int) $c['api_key_id']);
        if (ApiKeys::unusable($key) !== null) {
            return [null, 'invalid_grant'];
        }
        return [self::issueTokens($clientId, (int) $c['api_key_id'], bin2hex(random_bytes(16)), $key), ''];
    }

    /** @return array{0: ?array, 1: string} */
    public static function refresh(string $refresh, string $clientId): array
    {
        $t = self::token($refresh, 'refresh');
        if (!$t || ($clientId !== '' && $t['client_id'] !== $clientId)) {
            return [null, 'invalid_grant'];
        }
        $key = ApiKeys::find((int) $t['api_key_id']);
        if (ApiKeys::unusable($key) !== null) {
            return [null, 'invalid_grant'];
        }
        // rotation: the old pair stops working
        Database::connection()->prepare('UPDATE oauth_tokens SET revoked_at = UTC_TIMESTAMP() WHERE grant_id = ? AND revoked_at IS NULL')->execute([$t['grant_id']]);
        return [self::issueTokens($t['client_id'], (int) $t['api_key_id'], $t['grant_id'], $key), ''];
    }

    private static function issueTokens(string $clientId, int $keyId, string $grant, array $key): array
    {
        $limit = $key['expires_at'] ? strtotime($key['expires_at'] . ' UTC') : PHP_INT_MAX;
        $accessExp = min(time() + self::ACCESS_TTL, $limit);
        $refreshExp = min(time() + self::REFRESH_TTL, $limit);
        $access = 'incmcp_at_' . bin2hex(random_bytes(32));
        $refresh = 'incmcp_rt_' . bin2hex(random_bytes(32));
        $ins = Database::connection()->prepare('INSERT INTO oauth_tokens (token_hash, kind, grant_id, client_id, api_key_id, expires_at) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([hash('sha256', $access), 'access', $grant, $clientId, $keyId, gmdate('Y-m-d H:i:s', $accessExp)]);
        $ins->execute([hash('sha256', $refresh), 'refresh', $grant, $clientId, $keyId, gmdate('Y-m-d H:i:s', $refreshExp)]);
        return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => max(1, $accessExp - time()), 'refresh_token' => $refresh, 'scope' => 'mcp'];
    }

    // ---- tokens ------------------------------------------------------------------------

    private static function token(string $token, string $kind): ?array
    {
        $q = Database::connection()->prepare('SELECT * FROM oauth_tokens WHERE token_hash = ? AND kind = ? AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()');
        $q->execute([hash('sha256', $token), $kind]);
        return $q->fetch() ?: null;
    }

    /** The API key behind a bearer access token. @return array{0: ?array, 1: string} [key, error] */
    public static function keyForAccessToken(string $token): array
    {
        $t = self::token($token, 'access');
        if (!$t) {
            return [null, 'The access token is invalid or expired.'];
        }
        $key = ApiKeys::find((int) $t['api_key_id']);
        if (($why = ApiKeys::unusable($key)) !== null) {
            return [null, $why];
        }
        Database::connection()->prepare('UPDATE oauth_tokens SET last_used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$t['id']]);
        return [$key, ''];
    }

    /** Active connections (one row per grant) for Admin → API → Connect. */
    public static function connections(): array
    {
        return Database::connection()->query(
            "SELECT t.grant_id, t.client_id, t.api_key_id, k.name AS key_name, c.name AS client_name, c.redirect_uris,
                    MIN(t.created_at) AS connected_at, MAX(t.last_used_at) AS last_used_at
             FROM oauth_tokens t JOIN api_keys k ON k.id = t.api_key_id LEFT JOIN oauth_clients c ON c.client_id = t.client_id
             WHERE t.kind = 'refresh' AND t.revoked_at IS NULL AND t.expires_at > UTC_TIMESTAMP() AND k.revoked_at IS NULL
             GROUP BY t.grant_id, t.client_id, t.api_key_id, k.name, c.name, c.redirect_uris
             ORDER BY connected_at DESC"
        )->fetchAll();
    }

    public static function revokeGrant(string $grant): void
    {
        Database::connection()->prepare('UPDATE oauth_tokens SET revoked_at = UTC_TIMESTAMP() WHERE grant_id = ? AND revoked_at IS NULL')->execute([$grant]);
    }

    private static function revokeKeyClient(int $keyId, string $clientId): void
    {
        Database::connection()->prepare('UPDATE oauth_tokens SET revoked_at = UTC_TIMESTAMP() WHERE api_key_id = ? AND client_id = ? AND revoked_at IS NULL')->execute([$keyId, $clientId]);
    }

    /** Housekeeping (bin/cron.php): old codes, dead tokens, clients that never connected. */
    public static function cleanup(): void
    {
        $db = Database::connection();
        $db->exec('DELETE FROM oauth_codes WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
        $db->exec('DELETE FROM oauth_tokens WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 7 DAY) OR revoked_at < (UTC_TIMESTAMP() - INTERVAL 7 DAY)');
        $db->exec('DELETE c FROM oauth_clients c LEFT JOIN oauth_tokens t ON t.client_id = c.client_id WHERE t.id IS NULL AND c.created_at < (NOW() - INTERVAL 1 DAY)');
    }
}
