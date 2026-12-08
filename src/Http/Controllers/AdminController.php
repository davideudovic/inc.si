<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

/** Base for every signed-in admin screen: auth guard, security headers, rendering, flash messages. */
abstract class AdminController
{
    protected string $base;
    protected array $user;
    /** Set to 'admin' in subclasses that editors may not access. */
    protected ?string $requiredRole = null;

    public function __construct()
    {
        Session::start();
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Cache-Control: no-store, max-age=0');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        header('X-Content-Type-Options: nosniff');

        $this->base = Config::get('app.admin_path') . '/';
        $user = Auth::user();
        if (!$user) {
            Response::redirect($this->base);
        }
        $this->user = $user;
        if ($this->requiredRole === 'admin' && $user['role'] !== 'admin') {
            http_response_code(403);
            $this->render('forbidden', ['title' => 'No access']);
            exit;
        }
    }

    protected function render(string $template, array $data = []): void
    {
        // Admin screens run only our own scripts: injected markup can't execute code here.
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; "
            . "media-src 'self'; font-src 'self'; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
        echo View::render("admin/{$template}", $data + [
            'title'   => '',
            'user'    => $this->user,
            'base'    => $this->base,
            'section' => static::SECTION,
            'flash'   => ['success' => Session::flash('success'), 'error' => Session::flash('error')],
        ], 'admin/layout');
    }

    /** Abort POST handlers with a forged/expired token. */
    protected function requireCsrf(): void
    {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            Session::flash('error', 'Your session expired. Please try again.');
            Response::redirect($_SERVER['HTTP_REFERER'] ?? $this->base, 303);
        }
    }

    protected function redirect(string $adminPath, ?string $success = null, ?string $error = null): never
    {
        if ($success) Session::flash('success', $success);
        if ($error) Session::flash('error', $error);
        Response::redirect($this->base . ltrim($adminPath, '/'), 303);
    }

    protected function input(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    protected function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
