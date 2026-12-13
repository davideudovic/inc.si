<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\AuthorContact;
use App\Cms\Authors;
use App\Cms\MediaLibrary;
use App\Core\Database;
use App\Core\LoginLinks;
use App\Core\PasswordPolicy;

final class UserController extends AdminController
{
    public const SECTION = 'users';
    public const ROLES = [
        'admin' => 'Administrator - everything',
        'editor' => 'Editor - content, templates, media, 404',
        'author' => 'Author - public profile only, cannot sign in',
    ];

    protected ?string $requiredRole = 'admin';

    public function index(): void
    {
        $rows = Database::connection()->query(
            'SELECT u.*, c.path AS profile_path, c.status AS profile_status, m.path AS avatar,
                    (SELECT COUNT(*) FROM content WHERE author_id = u.id) AS items
             FROM users u LEFT JOIN content c ON c.id = u.profile_content_id LEFT JOIN media m ON m.id = u.avatar_media_id
             ORDER BY u.role = "author", u.is_organization, u.name'
        )->fetchAll();
        $this->render('users/index', ['title' => 'Users', 'items' => $rows, 'roles' => self::ROLES]);
    }

    public function create(): void
    {
        $role = $this->input('role') === 'author' ? 'author' : 'editor';
        $this->render('users/form', ['title' => $role === 'author' ? 'Add author' : 'Add user', 'item' => [
            'id' => null, 'email' => '', 'name' => '', 'role' => $role, 'is_active' => 1, 'job_title' => '', 'bio' => '',
            'avatar_media_id' => null, 'is_organization' => 0, 'contact_enabled' => 0, 'contact' => null, 'profile_content_id' => null, 'needs_password' => 0,
        ], 'roles' => self::ROLES, 'avatar' => null, 'profile' => null, 'link' => null]);
    }

    public function edit(int $id): void
    {
        $u = $this->find($id) ?? $this->redirect('users/', null, 'User not found.');
        $this->render('users/form', [
            'title' => 'Edit user', 'item' => $u, 'roles' => self::ROLES, 'link' => LoginLinks::latest($id),
            'avatar' => $u['avatar_media_id'] ? MediaLibrary::find((int) $u['avatar_media_id']) : null,
            'profile' => $u['profile_content_id'] ? \App\Cms\ContentRepo::find((int) $u['profile_content_id']) : null,
        ]);
    }

    public function save(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        $old = $id ? ($this->find($id) ?? $this->redirect('users/', null, 'User not found.')) : null;
        $back = $id ? "users/{$id}/edit/" : 'users/new/?role=' . rawurlencode($this->input('role'));
        $email = mb_strtolower($this->input('email'));
        $name = mb_substr($this->input('name'), 0, 120);
        $role = array_key_exists($r = $this->input('role'), self::ROLES) ? $r : 'editor';
        $active = isset($_POST['is_active']) ? 1 : 0;
        $password = (string) ($_POST['password'] ?? '');
        $avatar = (int) $this->input('avatar_media_id') ?: null;
        if ($avatar && !MediaLibrary::find($avatar)) {
            $avatar = null;
        }
        $extra = [
            'job_title' => mb_substr($this->input('job_title'), 0, 160),
            'bio' => mb_substr(preg_replace('/\s+/u', ' ', $this->input('bio')) ?? '', 0, 600),
            'avatar_media_id' => $avatar,
            'is_organization' => isset($_POST['is_organization']) ? 1 : 0,
        ];
        // Public contact details: kept even while switched off, shown on the site only with "Available to contact".
        [$contact, $contactError] = AuthorContact::fromInput((array) ($_POST['contact'] ?? []));
        $extra['contact_enabled'] = isset($_POST['contact_enabled']) ? 1 : 0;
        $extra['contact'] = $contact ? json_encode($contact, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        if ($contactError !== null) {
            $this->redirect($back . '#contact', null, $contactError);
        }
        if ($extra['contact_enabled'] && !$contact) {
            $this->redirect($back . '#contact', null, 'Available to contact: add at least one contact detail, or switch it off.');
        }
        $canSignIn = $role !== 'author';
        // Someone who signs in needs a password; an author promoted to editor gets one now.
        $needsPassword = $canSignIn && (!$id || ($old['password_hash'] ?? '') === '');
        // Instead of a password: e-mail a sign-in link (3 days); the user sets the password themselves.
        $invite = $needsPassword && isset($_POST['send_invite']);
        if ($invite && !$active) {
            $this->redirect($back, null, 'An invitation can only be sent to an active user.');
        }

        if ($name === '' && !$canSignIn) {
            $this->redirect($back, null, 'Authors need a name.');
        }
        if ($email === '' && !$canSignIn) {
            $email = null;
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->redirect($back, null, 'Enter a valid email address.');
        }
        if ($email !== null) {
            $dupe = $db->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
            $dupe->execute([$email, $id ?? 0]);
            if ($dupe->fetchColumn() > 0) {
                $this->redirect($back, null, 'A user with this email already exists.');
            }
        }
        if ($canSignIn && !$invite && ($needsPassword || $password !== '') && ($err = PasswordPolicy::check($password, (string) $email, $name))) {
            $this->redirect($back, null, $err);
        }
        if ($id === (int) $this->user['id'] && ($role !== 'admin' || !$active)) {
            $this->redirect($back, null, 'You cannot demote or deactivate your own account.');
        }

        $set = 'email = ?, name = ?, role = ?, is_active = ?, job_title = ?, bio = ?, avatar_media_id = ?, is_organization = ?, contact_enabled = ?, contact = ?';
        $values = [$email, $name ?: null, $role, $active, ...array_values($extra)];
        if ($id) {
            $db->prepare("UPDATE users SET {$set} WHERE id = ?")->execute([...$values, $id]);
            if (!$canSignIn && $old['role'] !== 'author') {
                // Now profile-only: end their sessions and remove the password.
                $db->prepare("UPDATE users SET password_hash = '', session_version = session_version + 1 WHERE id = ?")->execute([$id]);
            } elseif ($invite) {
                $db->prepare('UPDATE users SET password_hash = ?, needs_password = 1, password_changed_at = NULL WHERE id = ?')
                   ->execute([password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $id]);
            } elseif ($canSignIn && $password !== '') {
                // A new password signs the user out everywhere (their sessions belong to the old password).
                $db->prepare('UPDATE users SET password_hash = ?, needs_password = 0, password_changed_at = NOW(), session_version = session_version + 1 WHERE id = ?')
                   ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                LoginLinks::closeForUser($id, 'password set by an administrator');
                if ($id === (int) $this->user['id']) {
                    \App\Core\Auth::signOutOtherSessions($id);
                }
            }
        } else {
            // '' never verifies; an invited user gets a random password nobody knows until they set their own.
            $hash = !$canSignIn ? '' : password_hash($invite ? bin2hex(random_bytes(32)) : $password, PASSWORD_DEFAULT);
            $db->prepare("INSERT INTO users SET {$set}, password_hash = ?, needs_password = ?, password_changed_at = " . ($canSignIn && !$invite ? 'NOW()' : 'NULL'))
               ->execute([...$values, $hash, (int) $invite]);
            $id = (int) $db->lastInsertId();
        }

        if (isset($_POST['has_profile'])) {
            Authors::ensureProfile($id);
        }
        Authors::syncProfile($id);
        if ($invite) {
            [$ok, $msg] = $this->sendLink($id, 'invite');
            $ok ? $this->redirect('users/', "User saved. The invitation with a sign-in link was sent to {$email}; it works for " . LoginLinks::DAYS . ' days.')
                : $this->redirect("users/{$id}/edit/#signin", null, "User saved, but the invitation could not be sent ({$msg}). Try again with \"Send a new invitation\".");
        }
        $this->redirect('users/', ($canSignIn ? 'User' : 'Author') . ' saved.');
    }

    /**
     * POST users/{id}/login-link: a new sign-in link for 3 days. For a user who already has a password this is the
     * password reset: the old password stops working at once and every session ends. Users cannot reset their own.
     */
    public function loginLink(int $id): void
    {
        $this->requireCsrf();
        $u = $this->find($id) ?? $this->redirect('users/', null, 'User not found.');
        if ($id === (int) $this->user['id']) {
            $this->redirect("users/{$id}/edit/", null, 'You cannot reset your own password. Change it in My account, or ask another administrator.');
        }
        if ($u['role'] === 'author' || !$u['is_active'] || !$u['email']) {
            $this->redirect("users/{$id}/edit/", null, 'Only active users who can sign in (with an e-mail address) can get a sign-in link.');
        }
        $reset = !$u['needs_password'];
        \App\Core\AccountLock::unlock($id); // a new link from an administrator also lifts a lock
        Database::connection()->prepare('UPDATE users SET password_hash = ?, needs_password = 1, session_version = session_version + 1 WHERE id = ?')
            ->execute([password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $id]);
        [$ok, $msg] = $this->sendLink($id, $reset ? 'reset' : 'invite');
        if (!$ok) {
            $this->redirect("users/{$id}/edit/#signin", null, ($reset ? 'The password was reset, but the' : 'The') . " e-mail could not be sent ({$msg}). Try again.");
        }
        $this->redirect("users/{$id}/edit/#signin", ($reset ? 'Password reset: the old password no longer works and the user was signed out. ' : '')
            . "A sign-in link was sent to {$u['email']}; it works for " . LoginLinks::DAYS . ' days.');
    }

    /** Lift the lock after too many failed sign-ins (the password stays as it is). */
    public function unlock(int $id): void
    {
        $this->requireCsrf();
        $u = $this->find($id) ?? $this->redirect('users/', null, 'User not found.');
        \App\Core\AccountLock::unlock($id);
        $this->redirect("users/{$id}/edit/#signin", "{$u['email']} is unlocked and can sign in with the password again.");
    }

    /** @return array{0: bool, 1: string} */
    private function sendLink(int $id, string $purpose): array
    {
        $u = $this->find($id);
        [$token, $expires] = LoginLinks::create($id, $purpose, (int) $this->user['id']);
        return LoginLinks::send($u, $token, $purpose, $expires, (string) ($this->user['name'] ?: $this->user['email']));
    }

    /** Confirmation screen: choose who takes over the user's content. */
    public function confirmDelete(int $id): void
    {
        $u = $this->find($id) ?? $this->redirect('users/', null, 'User not found.');
        if ($id === (int) $this->user['id']) {
            $this->redirect('users/', null, 'You cannot delete your own account.');
        }
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM content WHERE author_id = ? AND id <> ?');
        $s->execute([$id, (int) $u['profile_content_id']]);
        $this->render('users/delete', [
            'title' => 'Delete user', 'item' => $u, 'items' => (int) $s->fetchColumn(),
            'profile' => $u['profile_content_id'] ? \App\Cms\ContentRepo::find((int) $u['profile_content_id']) : null,
            'others' => array_values(array_filter(Authors::options(), fn($o) => (int) $o['id'] !== $id)),
        ]);
    }

    public function delete(int $id): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        if ($id === (int) $this->user['id']) {
            $this->redirect('users/', null, 'You cannot delete your own account.');
        }
        $u = $this->find($id) ?? $this->redirect('users/', null, 'User not found.');
        $admins = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
        if ($u['role'] === 'admin' && $admins <= 1) {
            $this->redirect('users/', null, 'At least one active administrator must remain.');
        }
        $successor = (int) $this->input('successor_id') ?: null;
        if ($successor === $id || ($successor && !$this->find($successor))) {
            $successor = null;
        }
        $c = $db->prepare('SELECT COUNT(*) FROM content WHERE author_id = ? AND id <> ?');
        $c->execute([$id, (int) $u['profile_content_id']]);
        if ((int) $c->fetchColumn() > 0 && !$successor) {
            $this->redirect("users/{$id}/delete/", null, 'Choose who takes over this user\'s content.');
        }

        $r = Authors::deleteUser($id, $successor);
        $label = $u['name'] ?: $u['email'];
        $msg = "{$label} deleted.";
        if ($r['moved']) {
            $to = $this->find($successor);
            $msg .= " {$r['moved']} content item(s) moved to " . ($to['name'] ?: $to['email']) . '.';
        }
        if ($r['profile']) {
            $msg .= " Profile page removed; {$r['profile']} now redirects to /" . Authors::CATEGORY_SLUG . '.';
        }
        $this->redirect('users/', $msg);
    }

    private function find(?int $id): ?array
    {
        if (!$id) {
            return null;
        }
        $s = Database::connection()->prepare('SELECT * FROM users WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }
}
