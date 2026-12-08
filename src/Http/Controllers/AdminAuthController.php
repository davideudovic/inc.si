<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class AdminAuthController
{
    private string $base;

    public function __construct()
    {
        Session::start();
        $this->base = Config::get('app.admin_path') . '/';
        // Admin must never be indexed or cached.
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Cache-Control: no-store, max-age=0');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('X-Content-Type-Options: nosniff');
    }

    /** GET /humanadminportal/ - login form, or dashboard when signed in. */
    public function index(): void
    {
        if (Auth::user()) {
            (new DashboardController())->index();
            return;
        }
        echo View::render('admin/login', [
            'title' => 'Sign in',
            'base'  => $this->base,
            'error' => Session::flash('error'),
            'info'  => Session::flash('info'),
            'old_email' => Session::flash('old_email') ?? '',
        ], 'admin/layout-auth');
    }

    /** POST /humanadminportal/login */
    public function login(): void
    {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            Session::flash('error', 'Your session expired. Please try again.');
            Response::redirect($this->base, 303);
        }

        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $result = ($email === '' || $password === '')
            ? Auth::INVALID
            : Auth::attempt($email, $password, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        if ($result !== Auth::OK) {
            Session::flash('old_email', $email);
            Session::flash('error', match ($result) {
                Auth::LOCKED => 'Too many failed attempts. Please wait 15 minutes and try again.',
                Auth::ACCOUNT_LOCKED => 'Too many failed sign-ins: the account is locked, even the right password is refused for now. '
                    . 'If an account exists for this address, we e-mailed it a link to unlock it. An administrator can also unlock it in Users.',
                default => 'Incorrect email or password.',
            });
        }
        Response::redirect($this->base, 303);
    }

    /** GET /humanadminportal/link?t=… - sign in with an invite or reset link, then go set a password. */
    public function link(): void
    {
        $error = \App\Core\LoginLinks::signIn((string) ($_GET['t'] ?? ''), $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if ($error !== null) {
            Session::flash('error', $error);
            Response::redirect($this->base, 303);
        }
        Response::redirect($this->base . 'account/#password', 303);
    }

    /** GET /humanadminportal/unlock?t=… - unlock a locked account with the e-mailed link (does not sign in). */
    public function unlock(): void
    {
        if (\App\Core\AccountLock::unlockWithToken((string) ($_GET['t'] ?? ''))) {
            Session::flash('info', 'Your account is unlocked. Sign in with your password.');
        } else {
            Session::flash('error', 'This unlock link is not valid any more (it was used, it expired, or the account is not locked). Try to sign in: a locked account gets a new link by e-mail.');
        }
        Response::redirect($this->base, 303);
    }

    /** POST /humanadminportal/logout */
    public function logout(): void
    {
        if (Csrf::verify($_POST['_csrf'] ?? null)) {
            Auth::logout();
            Session::start();
            Session::flash('info', 'You have been signed out.');
        }
        Response::redirect($this->base, 303);
    }
}
