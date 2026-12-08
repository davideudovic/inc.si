<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\PasswordPolicy;
use App\Core\Session;
use App\Core\Settings;

/** My account: every signed-in user (admin or editor) manages their own profile, password and sessions. */
final class AccountController extends AdminController
{
    public const SECTION = 'account';
    private const MAX_WRONG_PASSWORD = 5; // wrong "current password" entries before the session is ended

    public function index(): void
    {
        $db = Database::connection();
        $s = $db->prepare('SELECT id, email, name, role, created_at, last_login_at, password_changed_at, needs_password FROM users WHERE id = ?');
        $s->execute([$this->user['id']]);
        $me = $s->fetch();
        $a = $db->prepare('SELECT ip, success, attempted_at FROM login_attempts WHERE email = ? ORDER BY attempted_at DESC, id DESC LIMIT 10');
        $a->execute([$me['email']]);
        $this->render('account/index', [
            'title' => 'My account',
            'me' => $me,
            'attempts' => $a->fetchAll(),
            'currentIp' => $_SERVER['REMOTE_ADDR'] ?? '',
            'roles' => UserController::ROLES,
            'link' => $me['needs_password'] ? \App\Core\LoginLinks::open((int) $me['id']) : null,
        ]);
    }

    public function saveProfile(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->user['id'];
        $name = mb_substr($this->input('name'), 0, 120);
        $email = mb_strtolower($this->input('email'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->redirect('account/', null, 'Enter a valid email address.');
        }
        $emailChanged = $email !== mb_strtolower($this->user['email']);
        if ($emailChanged) {
            // The email is the sign-in name: changing it needs the current password.
            $this->verifyCurrentPassword((string) ($_POST['current_password'] ?? ''), 'To change your email, enter your current password.');
            $dupe = $db->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
            $dupe->execute([$email, $id]);
            if ($dupe->fetchColumn() > 0) {
                $this->redirect('account/', null, 'Another user already signs in with this email.');
            }
        }
        $db->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name ?: null, $email, $id]);
        if ($emailChanged) {
            $this->notify($this->user['email'], 'Your sign-in email was changed',
                "The sign-in email of your Incrementum CMS account was changed to {$email}.");
        }
        $this->redirect('account/', $emailChanged ? "Profile saved. Sign in with {$email} from now on." : 'Profile saved.');
    }

    public function changePassword(): void
    {
        $this->requireCsrf();
        $id = (int) $this->user['id'];
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        // Signed in with an invite or reset link and no password yet: there is no current password to ask for.
        $first = (int) ($this->user['needs_password'] ?? 0) === 1;
        $hash = $first ? '' : $this->verifyCurrentPassword($current, 'Enter your current password.');
        if ($new !== $confirm) {
            $this->redirect('account/#password', null, 'The new password and its repetition are not the same.');
        }
        if (!$first && password_verify($new, $hash)) {
            $this->redirect('account/#password', null, 'The new password must be different from the current one.');
        }
        if ($err = PasswordPolicy::check($new, $this->user['email'], (string) $this->user['name'])) {
            $this->redirect('account/#password', null, $err);
        }
        Database::connection()->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW(), needs_password = 0 WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
        \App\Core\LoginLinks::closeForUser($id, 'password set');
        \App\Core\Session::forget('login_link_id');
        Auth::signOutOtherSessions($id);
        if ($first) {
            $this->redirect('account/', 'Password set. From now on you sign in with your e-mail and this password; the link no longer works.');
        }
        $this->notify($this->user['email'], 'Your password was changed',
            'The password of your Incrementum CMS account was changed. Any other signed-in devices were signed out.');
        $this->redirect('account/', 'Password changed. Other devices were signed out.');
    }

    public function signOutOthers(): void
    {
        $this->requireCsrf();
        Auth::signOutOtherSessions((int) $this->user['id']);
        $this->redirect('account/#security', 'All other devices were signed out. This one stays signed in.');
    }

    /** Returns the current hash when the password is right; otherwise redirects back (and ends the session after repeated failures). */
    private function verifyCurrentPassword(string $password, string $emptyMessage): string
    {
        $s = Database::connection()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $s->execute([$this->user['id']]);
        $hash = (string) $s->fetchColumn();
        if ($password === '') {
            $this->redirect('account/', null, $emptyMessage);
        }
        if (!password_verify($password, $hash)) {
            $fails = (int) Session::get('account_pw_fails', 0) + 1;
            Session::set('account_pw_fails', $fails);
            if ($fails >= self::MAX_WRONG_PASSWORD) {
                Auth::logout();
                Session::start();
                Session::flash('error', 'Too many wrong passwords. You were signed out for safety.');
                \App\Core\Response::redirect($this->base, 303);
            }
            $this->redirect('account/', null, 'The current password is not correct.');
        }
        Session::forget('account_pw_fails');
        return $hash;
    }

    /** Security notice to the account's own address; a mail failure never blocks the change. */
    private function notify(string $to, string $subject, string $body): void
    {
        try {
            $site = (string) (Settings::get('site_name') ?: 'Incrementum');
            $when = date('j. n. Y \o\b H:i');
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            Mailer::send([$to], "{$subject} | {$site}", "{$body}\n\nTime: {$when}\nIP address: {$ip}\n\nIf this wasn't you, contact the administrator right away.");
        } catch (\Throwable) {
            // ignored on purpose
        }
    }
}
