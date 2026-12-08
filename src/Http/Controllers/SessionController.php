<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Session;

/**
 * Session-timeout UI support (pattern from the Incrementum CRM: "Si še tukaj?" / "Seja je potekla").
 * Deliberately not an AdminController: checking the status must not extend the session.
 */
final class SessionController
{
    public function __construct()
    {
        Session::start();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
    }

    /** GET: remaining seconds + a valid CSRF token (lets a stale page keep working after re-login in another tab). */
    public function status(): void
    {
        $remaining = Auth::remaining();
        echo json_encode([
            'authenticated' => $remaining > 0,
            'remaining'     => $remaining,
            'lifetime'      => (int) Config::get('auth.session_lifetime'),
            'csrf'          => $remaining > 0 ? Csrf::token() : null,
        ]);
    }

    /** POST "I'm still here": extends the session. */
    public function extend(): void
    {
        if (!Csrf::verify($_POST['_csrf'] ?? null) || !Auth::user()) { // Auth::user() slides the expiry
            http_response_code(401);
            echo json_encode(['authenticated' => false]);
            return;
        }
        echo json_encode(['authenticated' => true, 'remaining' => Auth::remaining()]);
    }
}
