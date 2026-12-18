<?php use App\Core\{View, Csrf, Icons};
$nav = [
    'dashboard'  => ['Dashboard', '', null, 'layout-dashboard'],
    'stats'      => ['Statistics', 'stats/', null, 'chart-line'],
    'content'    => ['Content', 'content/', null, 'file-text'],
    'categories' => ['Categories', 'categories/', null, 'folders'],
    'media'      => ['Media', 'media/', null, 'photo'],
    'forms'      => ['Forms', 'forms/', 'admin', 'inbox'],
    '404'        => ['404 & Redirects', '404/', null, 'route'],
    'design'     => ['Design', 'design/', null, 'palette'],
    'api'        => ['API', 'api/', 'admin', 'plug-connected'],
    'users'      => ['Users', 'users/', 'admin', 'users'],
    'settings'   => ['Settings', 'settings/', 'admin', 'settings'],
];
$sub = [
    'stats'   => ['list' => ['Overview', 'stats/'], 'visitors' => ['Visitors', 'stats/visitors/'], 'searches' => ['Searches', 'stats/searches/']],
    'content' => ['list' => ['All content', 'content/'], 'new' => ['Add new', 'content/new/'], 'templates' => ['Templates', 'templates/'], 'data' => ['Data', 'data/']],
    'forms'   => ['list' => ['Submissions', 'forms/'], 'forms' => ['Forms', 'forms/forms/'], 'settings' => ['Settings', 'forms/settings/']],
    'api'     => ['list' => ['Access keys', 'api/'], 'connect' => ['Connect AI', 'api/connect/'], 'log' => ['Log', 'api/log/'], 'instructions' => ['Instructions for AI', 'api/instructions/']],
    'media'   => ['list' => ['Library', 'media/'], 'categories' => ['Categories', 'media/categories/'], 'icons' => ['Icons', 'media/icons/']],
];
$active = in_array($section, ['templates'], true) ? 'content' : $section;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= View::e($title) ?> | Inc.si Admin</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="stylesheet" href="/assets/css/admin.css?v=28">
    <meta name="csrf-token" content="<?= View::e(Csrf::token()) ?>">
</head>
<body class="admin" data-admin-base="<?= View::e($base) ?>" data-session-remaining="<?= (int) \App\Core\Auth::remaining() ?>">
<aside class="sidebar">
    <a class="sidebar-brand" href="<?= View::e($base) ?>">
        <img src="/assets/brand/inc-si-icon.svg" alt="Inc.si" width="554" height="434">
    </a>
    <nav class="sidebar-nav" aria-label="Admin">
        <?php foreach ($nav as $key => [$label, $href, $role, $icon]):
            if ($role && $user['role'] !== $role) continue; ?>
            <a href="<?= View::e($base . $href) ?>" class="<?= $active === $key ? 'is-active' : '' ?>"><?= Icons::svg($icon, 20) ?><?= View::e($label) ?></a>
            <?php if ($active === $key && isset($sub[$key])): ?>
                <div class="sidebar-sub">
                    <?php foreach ($sub[$key] as $sk => [$sl, $sh]): ?>
                        <a href="<?= View::e($base . $sh) ?>" class="<?= ($subActive ?? 'list') === $sk ? 'is-active' : '' ?>"><?= View::e($sl) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-user">
        <a class="sidebar-account<?= $section === 'account' ? ' is-active' : '' ?>" href="<?= View::e($base) ?>account/" title="My account: profile, password, security">
            <?= Icons::svg('user-circle', 24) ?>
            <span><strong><?= View::e($user['name'] ?: $user['email']) ?></strong><small>My account</small></span>
        </a>
        <form method="post" action="<?= View::e($base) ?>logout">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-outline"><?= Icons::svg('logout', 16) ?>Sign out</button>
        </form>
    </div>
</aside>
<main class="admin-main">
    <?php if ((int) ($user['needs_password'] ?? 0) === 1 && ($section ?? '') !== 'account'): $pl = \App\Core\LoginLinks::open((int) $user['id']); ?>
        <div class="alert-warn">You signed in with a link<?= $pl ? ' that works until <strong>' . View::e(\App\Core\Format::date($pl['expires_at'], true)) . '</strong>' : '' ?>. <a href="<?= View::e($base) ?>account/#password">Set your password</a> before then, or you will need a new link from an administrator.</div>
    <?php endif; ?>
    <?php if ($flash['success']): ?><div class="alert alert-success" role="status"><?= Icons::svg('circle-check', 20) ?><span><?= View::e($flash['success']) ?></span></div><?php endif; ?>
    <?php if ($flash['error']): ?><div class="alert alert-error" role="alert"><?= Icons::svg('alert-circle', 20) ?><span><?= View::e($flash['error']) ?></span></div><?php endif; ?>
    <?= $content ?>
</main>
<div class="modal" id="session-warning" hidden role="alertdialog" aria-modal="true" aria-labelledby="sw-title">
    <div class="modal-box session-box">
        <h2 id="sw-title">Are you still there?</h2>
        <p>For security, you'll be signed out automatically in <strong data-session-countdown>--</strong> seconds.</p>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" data-session-logout>Sign me out</button>
            <button type="button" class="btn btn-primary" data-session-extend>I'm still here</button>
        </div>
    </div>
</div>
<div class="modal" id="session-expired" hidden role="alertdialog" aria-modal="true" aria-labelledby="se-title">
    <div class="modal-box session-box">
        <h2 id="se-title">Session expired</h2>
        <p>You were signed out after a period of inactivity. <strong>This page stays open</strong> so you can copy or save unsaved work.</p>
        <p class="muted small">Sign in in a new tab, come back here and check the session. Your unsaved changes will then save normally.</p>
        <div class="modal-actions">
            <a class="btn btn-secondary" href="<?= View::e($base) ?>" target="_blank" rel="noopener">Open sign-in in a new tab<?= Icons::svg('external-link', 16) ?></a>
            <button type="button" class="btn btn-primary" data-session-check>Check session</button>
        </div>
    </div>
</div>
<script src="/assets/js/admin.js?v=18" defer></script>
</body>
</html>
