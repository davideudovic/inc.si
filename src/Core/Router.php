<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [];
    /** @var callable|null */
    private $fallback = null;

    public function get(string $path, callable $handler): void  { $this->routes['GET'][$path] = $handler; }
    public function post(string $path, callable $handler): void { $this->routes['POST'][$path] = $handler; }
    public function patch(string $path, callable $handler): void { $this->routes['PATCH'][$path] = $handler; }
    public function delete(string $path, callable $handler): void { $this->routes['DELETE'][$path] = $handler; }

    /** Called when no route matches (redirects, CMS content, 404 logging). */
    public function fallback(callable $handler): void { $this->fallback = $handler; }

    public function dispatch(string $method, string $uri): void
    {
        $path = rawurldecode(parse_url($uri, PHP_URL_PATH) ?: '/');

        if ([$handler, $params] = $this->match($method, $path)) {
            $handler(...$params);
            return;
        }

        // Canonical trailing-slash redirect (SEO: one URL per resource).
        if ($method === 'GET') {
            $alt = str_ends_with($path, '/') ? rtrim($path, '/') : $path . '/';
            if ($alt !== '' && $this->match('GET', $alt)) {
                $qs = parse_url($uri, PHP_URL_QUERY);
                Response::redirect($alt . ($qs ? "?{$qs}" : ''), 301);
            }
        }

        if ($this->fallback) {
            ($this->fallback)($method, $path);
            return;
        }
        Response::notFound();
    }

    /** Supports {name} segments matching digits, e.g. /content/{id}/edit/ */
    private function match(string $method, string $path): ?array
    {
        if (isset($this->routes[$method][$path])) {
            return [$this->routes[$method][$path], []];
        }
        foreach ($this->routes[$method] ?? [] as $pattern => $handler) {
            if (!str_contains($pattern, '{')) {
                continue;
            }
            $regex = '#^' . preg_replace('#\\\\\{\w+\\\\\}#', '(\d+)', preg_quote($pattern, '#')) . '$#';
            if (preg_match($regex, $path, $m)) {
                return [$handler, array_map('intval', array_slice($m, 1))];
            }
        }
        return null;
    }
}
