<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\ApiGuide;
use App\Cms\ApiKeys;
use App\Cms\ApiSpec;
use App\Cms\OAuth;
use App\Core\Config;
use App\Core\Settings;

/**
 * MCP server (Model Context Protocol, Streamable HTTP without streaming: one JSON-RPC answer per POST) at /mcp.
 * Claude.ai and ChatGPT connect with just the URL: OAuth (OAuthController) binds the connection to an API key.
 * The tools are generated from the OpenAPI description (ApiSpec) and run through ApiController::call(), so they have
 * exactly the same permissions, checks and log as the REST API.
 */
final class McpController
{
    private const PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function handle(): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            exit;
        }
        $key = $this->authenticate();
        $msg = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($msg)) {
            $this->send(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
        }
        if (array_is_list($msg)) { // batch (2025-03-26)
            $out = array_values(array_filter(array_map(fn($m) => is_array($m) ? $this->message($m, $key) : null, $msg)));
            $out ? $this->send($out) : $this->accepted();
        }
        $r = $this->message($msg, $key);
        $r === null ? $this->accepted() : $this->send($r);
    }

    private function authenticate(): array
    {
        $auth = trim($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $why = 'Connect through OAuth.';
        if (preg_match('/^Bearer\s+(incmcp_at_[a-f0-9]{64})$/', $auth, $m)) {
            [$key, $why] = OAuth::keyForAccessToken($m[1]);
            if ($key) return $key;
        } elseif (str_contains($auth, 'inc_pk_')) { // clients that let you set the header yourself
            [$key, $why] = ApiKeys::fromRequest();
            if ($key) return $key;
        }
        http_response_code(401);
        header('WWW-Authenticate: Bearer resource_metadata="' . self::base() . '/.well-known/oauth-protected-resource", error="invalid_token", error_description="' . addslashes((string) $why) . '"');
        header('Content-Type: application/json');
        echo json_encode(['error' => 'invalid_token', 'error_description' => $why]);
        exit;
    }

    /** One JSON-RPC message; null for notifications. */
    private function message(array $m, array $key): ?array
    {
        $id = $m['id'] ?? null;
        $method = (string) ($m['method'] ?? '');
        if (!array_key_exists('id', $m)) {
            return null; // notification (initialized, cancelled ...)
        }
        $p = is_array($m['params'] ?? null) ? $m['params'] : [];
        try {
            $result = match ($method) {
                'initialize' => [
                    'protocolVersion' => in_array($p['protocolVersion'] ?? '', self::PROTOCOLS, true) ? $p['protocolVersion'] : self::PROTOCOLS[0],
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => ['name' => 'inc.si', 'title' => (string) Settings::get('site_name') . ' content', 'version' => ApiGuide::VERSION],
                    'instructions' => 'Tools to write and edit articles and pages on inc.si. Always call get_instructions first and follow them '
                        . '(workflow, house rules, design system), then get_elements. Your permissions are in get_key_info. Nothing can be deleted.',
                ],
                'ping' => new \stdClass(),
                'tools/list' => ['tools' => array_values(array_map(fn($t) => array_diff_key($t, ['_op' => 1]), self::tools()))],
                'tools/call' => $this->call((string) ($p['name'] ?? ''), is_array($p['arguments'] ?? null) ? $p['arguments'] : [], $key),
                'resources/list' => ['resources' => []],
                'prompts/list' => ['prompts' => []],
                default => throw new \DomainException("Method not found: {$method}", -32601),
            };
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
        } catch (\DomainException $e) {
            return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $e->getCode() ?: -32602, 'message' => $e->getMessage()]];
        }
    }

    private function call(string $name, array $args, array $key): array
    {
        $tools = self::tools();
        $t = $tools[$name] ?? throw new \DomainException("Unknown tool: {$name}", -32602);
        [$method, $path, $opParams, $hasBody] = $t['_op'];
        $id = null;
        $query = [];
        foreach ($opParams as $pp) {
            if (!array_key_exists($pp['name'], $args)) continue;
            if ($pp['in'] === 'path') {
                $id = (int) $args[$pp['name']];
            } else {
                $query[$pp['name']] = $args[$pp['name']];
            }
            unset($args[$pp['name']]);
        }
        if (str_contains($path, '{id}') && !$id) {
            throw new \DomainException('Missing argument: id', -32602);
        }
        $action = $path === '/' ? 'index' : str_replace(['/{id}', '/'], ['.one', '.'], ltrim($path, '/'));
        $realPath = '/api/v1' . ($path === '/' ? '' : str_replace('{id}', (string) $id, $path));
        [$status, $data] = ApiController::call($key, $method, $action, $id, $realPath, $query, $hasBody ? $args : null);
        $text = $name === 'get_instructions' && isset($data['instructions'])
            ? $data['instructions'] . "\n\n" . ($data['next'] ?? '')
            : json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return ['content' => [['type' => 'text', 'text' => $text]], 'structuredContent' => $data, 'isError' => $status >= 400];
    }

    /** Tools from the OpenAPI description: name => {name, title, description, inputSchema, annotations, _op}. */
    public static function tools(): array
    {
        static $tools = null;
        if ($tools !== null) return $tools;
        $spec = ApiSpec::openapi(self::base());
        $schemas = $spec['components']['schemas'] ?? [];
        $spec['paths'] = ['/' => ['get' => ['operationId' => 'getKeyInfo', 'summary' => 'Your access key: name, permissions, expiry, whether the instructions were read']]] + $spec['paths'];
        $tools = [];
        foreach ($spec['paths'] as $path => $ops) {
            foreach ($ops as $method => $op) {
                $opId = (string) ($op['operationId'] ?? '');
                if ($opId === '' || str_ends_with($opId, 'Post')) continue; // POST twins of PATCH
                $props = [];
                $required = [];
                foreach ($op['parameters'] ?? [] as $pp) {
                    $props[$pp['name']] = ($pp['schema'] ?? ['type' => 'string']) + (isset($pp['description']) ? ['description' => $pp['description']] : []);
                    if (!empty($pp['required'])) $required[] = $pp['name'];
                }
                $body = $op['requestBody']['content']['application/json']['schema'] ?? null;
                if ($body) {
                    $b = self::resolve($body, $schemas);
                    $props += $b['properties'] ?? [];
                    if (empty($op['parameters']) || $method === 'post') {
                        $required = array_merge($required, $b['required'] ?? []);
                    }
                }
                $name = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $opId));
                $readOnly = $method === 'get';
                $tools[$name] = [
                    'name' => $name,
                    'title' => ucfirst(str_replace('_', ' ', $name)),
                    'description' => (string) ($op['summary'] ?? $name) . ($name === 'get_instructions' ? '. Call this FIRST in every conversation and follow it.' : ''),
                    'inputSchema' => ['type' => 'object', 'properties' => $props ?: new \stdClass()] + ($required ? ['required' => array_values(array_unique($required))] : []),
                    'annotations' => ['readOnlyHint' => $readOnly, 'destructiveHint' => false, 'idempotentHint' => $readOnly, 'openWorldHint' => false],
                    '_op' => [strtoupper($method), $path, $op['parameters'] ?? [], $body !== null],
                ];
            }
        }
        return $tools;
    }

    private static function resolve(array $s, array $schemas, int $depth = 0): array
    {
        if (isset($s['$ref']) && $depth < 8) {
            $s = $schemas[substr($s['$ref'], strlen('#/components/schemas/'))] ?? ['type' => 'object'];
        }
        foreach (['properties', 'items'] as $k) {
            if (isset($s[$k]) && is_array($s[$k])) {
                $s[$k] = $k === 'items' ? self::resolve($s[$k], $schemas, $depth + 1) : array_map(fn($x) => is_array($x) ? self::resolve($x, $schemas, $depth + 1) : $x, $s[$k]);
            }
        }
        return $s;
    }

    public static function base(): string
    {
        $u = rtrim((string) Settings::get('site_url'), '/');
        if ($u === '' || Config::get('app.debug')) {
            $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            $u = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        return $u;
    }

    private function send(array $data): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function accepted(): never
    {
        http_response_code(202);
        exit;
    }
}
