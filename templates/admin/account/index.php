<?php use App\Core\{View, Csrf, Format, Icons, PasswordPolicy}; ?>
<div class="page-head"><h1>My account</h1></div>

<div class="grid-2 align-start">
    <div>
        <form method="post" action="<?= View::e($base) ?>account/profile" class="card" id="profile">
            <?= Csrf::field() ?>
            <h2>Profile</h2>
            <label class="field"><span>Name</span>
                <input type="text" name="name" value="<?= View::e($me['name']) ?>" maxlength="120" autocomplete="name"></label>
            <label class="field"><span>Email (you sign in with it)</span>
                <input type="email" name="email" value="<?= View::e($me['email']) ?>" required autocomplete="username" data-original="<?= View::e($me['email']) ?>"></label>
            <label class="field" data-email-password hidden><span>Current password</span>
                <input type="password" name="current_password" autocomplete="current-password">
                <p class="help">Needed only when you change the email.</p></label>
            <div class="form-actions"><button class="btn btn-primary">Save profile</button></div>
        </form>

        <form method="post" action="<?= View::e($base) ?>account/password" class="card" id="password">
            <?= Csrf::field() ?>
            <?php if ($me['needs_password']): ?>
            <h2>Set your password</h2>
            <div class="alert-warn">You signed in with a link from an administrator. <?= $link ? 'It works until <strong>' . View::e(Format::date($link['expires_at'], true)) . '</strong>.' : '' ?>
                Choose a password now: after that the link stops working and you sign in with your e-mail and password.</div>
            <?php else: ?>
            <h2>Password</h2>
            <p class="muted small">Last changed: <?= $me['password_changed_at'] ? View::e(Format::date($me['password_changed_at'], true)) : 'not recorded yet' ?>.
                Changing it signs out your other devices. Forgotten passwords can only be reset by another administrator.</p>
            <?php endif; ?>
            <input type="text" name="username" value="<?= View::e($me['email']) ?>" autocomplete="username" hidden>
            <?php if (!$me['needs_password']): ?>
            <label class="field"><span>Current password</span>
                <input type="password" name="current_password" required autocomplete="current-password"></label>
            <?php endif; ?>
            <label class="field"><span>New password</span>
                <input type="password" name="new_password" required minlength="<?= PasswordPolicy::MIN ?>" autocomplete="new-password" data-pw-new>
                <p class="help"><?= View::e(PasswordPolicy::help()) ?></p></label>
            <label class="field"><span>Repeat the new password</span>
                <input type="password" name="confirm_password" required minlength="<?= PasswordPolicy::MIN ?>" autocomplete="new-password" data-pw-confirm></label>
            <label class="check"><input type="checkbox" data-pw-show> Show passwords</label>
            <div class="form-actions"><button class="btn btn-primary"><?= $me['needs_password'] ? 'Set password' : 'Change password' ?></button></div>
        </form>
    </div>

    <div>
        <div class="card">
            <h2>Account</h2>
            <dl class="meta-list">
                <dt>Role</dt><dd><?= View::e($roles[$me['role']] ?? $me['role']) ?></dd>
                <dt>Account created</dt><dd><?= View::e(Format::date($me['created_at'])) ?></dd>
                <dt>Last sign-in</dt><dd><?= $me['last_login_at'] ? View::e(Format::date($me['last_login_at'], true)) : '-' ?></dd>
            </dl>
            <p class="muted small">Your role can be changed by an administrator in Users.</p>
        </div>

        <div class="card" id="security">
            <h2>Security</h2>
            <p>Signed in on another computer or phone you no longer use? Sign out everywhere except here.</p>
            <form method="post" action="<?= View::e($base) ?>account/sign-out-others" class="form-actions" style="justify-content:flex-start">
                <?= Csrf::field() ?>
                <button class="btn btn-secondary"><?= Icons::svg('logout', 16) ?>Sign out other devices</button>
            </form>
            <h3>Recent sign-ins</h3>
            <?php if (!$attempts): ?><p class="muted">No sign-ins recorded yet.</p><?php else: ?>
            <table class="table small">
                <thead><tr><th>When</th><th>IP address</th><th>Result</th></tr></thead>
                <tbody>
                <?php foreach ($attempts as $t): ?>
                    <tr>
                        <td><?= View::e(Format::date($t['attempted_at'], true)) ?></td>
                        <td class="mono"><?= View::e($t['ip']) ?><?= $t['ip'] === $currentIp ? ' <span class="muted">(this device)</span>' : '' ?></td>
                        <td><?= $t['success'] ? '<span class="status-ok">' . Icons::svg('circle-check', 16) . ' Signed in</span>' : '<span class="status-fail">' . Icons::svg('alert-circle', 16) . ' Wrong password</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="muted small">If you see sign-ins you don't recognise, change your password.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
