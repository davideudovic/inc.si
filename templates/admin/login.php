<?php use App\Core\{View, Csrf, Icons}; ?>
<main class="auth-wrap">
    <div class="auth-card">
        <img class="auth-logo" src="/assets/brand/logo-incrementum.png" alt="Incrementum" width="930" height="283">
        <p class="eyebrow">Admin portal</p>

        <?php if ($error): ?>
            <div class="alert alert-error" role="alert"><?= Icons::svg('alert-circle', 20) ?><span><?= View::e($error) ?></span></div>
        <?php elseif ($info): ?>
            <div class="alert alert-info" role="status"><?= Icons::svg('info-circle', 20) ?><span><?= View::e($info) ?></span></div>
        <?php endif; ?>

        <form method="post" action="<?= View::e($base) ?>login" novalidate>
            <?= Csrf::field() ?>
            <label class="field">
                <span>Email</span>
                <input type="email" name="email" value="<?= View::e($old_email) ?>" autocomplete="username" required autofocus>
            </label>
            <label class="field">
                <span>Password</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Sign in</button>
        </form>
    </div>
    <p class="auth-foot">&copy; <?= date('Y') ?> Incrementum</p>
</main>
