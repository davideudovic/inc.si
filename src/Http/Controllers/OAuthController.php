<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\ApiKeys;
use App\Cms\OAuth;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Session;
use App\Core\View;

/**
 * OAuth endpoints for the MCP connector: discovery metadata, dynamic client registration, the consent page where the
 * user confirms an access key (pasted, or chosen from the list when signed in as an administrator), and the token endpoint.
 */
final class OAuthController
{
    private string $base;

    public function __construct()
    {
        $this->base = McpController::base();
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
    }

    /** /.well-known/oauth-protected-resource (RFC 9728) */
    public function resource(): void
    {
        $this->json(['resource' => "{$this->base}/mcp", 'authorization_servers' => [$this->base], 'bearer_methods_supported' => ['header'],
                     'resource_name' => 'inc.si', 'resource_documentation' => "{$this->base}/api/v1/openapi.json"]);
    }

    /** /.well-known/oauth-authorization-server (RFC 8414), also served as openid-configuration for clients that look there. */
    public function metadata(): void
    {
        $this->json([
            'issuer' => $this->base,
            'authorization_endpoint' => "{$this->base}/oauth/authorize",
            'token_endpoint' => "{$this->base}/oauth/token",
            'registration_endpoint' => "{$this->base}/oauth/register",
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => ['mcp'],
        ]);
    }

    /** POST /oauth/register (RFC 7591) */
    public function register(): void
    {
        $in = json_decode(file_get_contents('php://input') ?: '', true);
        [$c, $err] = OAuth::register(is_array($in) ? $in : [], $_SERVER['REMOTE_ADDR'] ?? '');
        if (!$c) {
            $this->json(['error' => 'invalid_client_metadata', 'error_description' => $err], 400);
        }
        $this->json(['client_id' => $c['client_id'], 'client_name' => $c['name'], 'redirect_uris' => $c['redirect_uris'],
                     'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'],
                     'client_id_issued_at' => strtotime($c['created_at'])], 201);
    }

    /** GET and POST /oauth/authorize: the consent page. */
    public function authorize(): void
    {
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'");
        Session::start();
        $q = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        $client = OAuth::client((string) ($q['client_id'] ?? ''));
        $redirect = (string) ($q['redirect_uri'] ?? ($client['redirect_uris'][0] ?? ''));
        if (!$client || $redirect === '' || !OAuth::redirectAllowed($client, $redirect)) {
            $this->page(null, 'This connection request is not valid (unknown app or return address). Start connecting again from Claude or ChatGPT.');
        }
        $state = (string) ($q['state'] ?? '');
        if (($q['response_type'] ?? '') !== 'code' || ($q['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', (string) ($q['code_challenge'] ?? ''))) {
            $this->back($redirect, ['error' => 'invalid_request', 'error_description' => 'response_type=code and PKCE (S256) are required', 'state' => $state]);
        }
        $user = Auth::user();
        $admin = $user && $user['role'] === 'admin';
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                $error = 'The page expired. Please try again.';
            } elseif (isset($_POST['deny'])) {
                $this->back($redirect, ['error' => 'access_denied', 'state' => $state]);
            } else {
                [$key, $error] = $admin && !empty($_POST['key_id'])
                    ? [($k = ApiKeys::find((int) $_POST['key_id'])) && ApiKeys::unusable($k) === null ? $k : null, 'This key can not be used (revoked or expired).']
                    : ApiKeys::fromString((string) ($_POST['key'] ?? ''));
                if ($key) {
                    if (!$key['expires_at'] || strtotime($key['expires_at'] . ' UTC') > time()) {
                        $code = OAuth::issueCode($client['client_id'], (int) $key['id'], $redirect, (string) $q['code_challenge']);
                        Database::connection()->prepare("INSERT INTO api_log (key_id, method, path, status, summary, ip, created_at) VALUES (?, 'OAUTH', '/oauth/authorize', 200, ?, ?, UTC_TIMESTAMP())")
                            ->execute([$key['id'], mb_substr('Connected ' . OAuth::clientLabel($client, $redirect) . ' (MCP)' . ($admin ? " by {$user['email']}" : ''), 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
                        $this->back($redirect, ['code' => $code, 'state' => $state, 'iss' => $this->base]);
                    }
                }
            }
        }
        $keys = $admin ? Database::connection()->query("SELECT id, name, expires_at FROM api_keys WHERE revoked_at IS NULL AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP()) ORDER BY expires_at IS NULL DESC, name")->fetchAll() : [];
        $this->page([
            'app' => OAuth::clientLabel($client, $redirect), 'host' => parse_url($redirect, PHP_URL_HOST),
            'hidden' => array_intersect_key($q, array_flip(['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource'])),
            'keys' => $keys, 'admin' => $admin,
        ], $error);
    }

    /** POST /oauth/token */
    public function token(): void
    {
        $in = $_POST ?: (json_decode(file_get_contents('php://input') ?: '', true) ?: []);
        $client = (string) ($in['client_id'] ?? '');
        [$out, $err] = match ((string) ($in['grant_type'] ?? '')) {
            'authorization_code' => OAuth::exchangeCode((string) ($in['code'] ?? ''), $client, (string) ($in['redirect_uri'] ?? ''), (string) ($in['code_verifier'] ?? '')),
            'refresh_token' => OAuth::refresh((string) ($in['refresh_token'] ?? ''), $client),
            default => [null, 'unsupported_grant_type'],
        };
        $out ? $this->json($out) : $this->json(['error' => $err], 400);
    }

    private function page(?array $d, ?string $error): never
    {
        echo View::render('oauth/authorize', ['title' => 'Connect to inc.si', 'd' => $d, 'error' => $error], 'admin/layout-auth');
        exit;
    }

    private function back(string $redirect, array $params): never
    {
        header('Location: ' . $redirect . (str_contains($redirect, '?') ? '&' : '?') . http_build_query(array_filter($params, fn($v) => $v !== '')), true, 302);
        exit;
    }

    private function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
