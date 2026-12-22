<?php use App\Core\{View, Format}; ?>
<div class="page-head">
    <h1>Users</h1>
    <div class="actions">
        <a class="btn btn-secondary" href="<?= View::e($base) ?>users/new/?role=author">Add author</a>
        <a class="btn btn-primary" href="<?= View::e($base) ?>users/new/">Add user</a>
    </div>
</div>
<table class="table">
    <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Content</th><th>Profile</th><th>Last login</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $u): $self = (int) $u['id'] === (int) $user['id']; $author = $u['role'] === 'author'; ?>
        <tr>
            <td><div class="user-cell">
                <?php if ($u['avatar']): ?><img class="user-avatar" src="<?= View::e($u['avatar']) ?>" alt=""><?php else: ?><span class="user-avatar" aria-hidden="true"><?= View::e(\App\Cms\Authors::initials((string) ($u['name'] ?: $u['email']))) ?></span><?php endif; ?>
                <div><a class="strong" href="<?= View::e($base) ?>users/<?= (int) $u['id'] ?>/edit/"><?= View::e($u['name'] ?: $u['email']) ?></a>
                <?php if ($self): ?><span class="badge badge-brand">You</span><?php endif; ?>
                <div class="muted small"><?= View::e($u['job_title'] ?: ($u['email'] ?? '')) ?></div></div>
            </div></td>
            <td><span class="badge role role-<?= View::e($u['role']) ?>"><?= View::e(['admin' => 'Administrator', 'editor' => 'Editor', 'author' => 'Author'][$u['role']] ?? ucfirst($u['role'])) ?></span></td>
            <td><span class="badge <?= $u['is_active'] ? 'badge-success' : '' ?>"><?= $u['is_active'] ? 'Active' : 'Disabled' ?></span><?php if ($u['locked_at']): ?> <span class="badge badge-danger" title="Locked after too many failed sign-ins">Locked</span><?php endif; ?></td>
            <td><?= (int) $u['items'] ?></td>
            <td class="small"><?php if ($u['profile_path']): ?><a href="<?= View::e($u['profile_path']) ?>" target="_blank" rel="noopener"><?= View::e($u['profile_path']) ?></a><?php if ($u['profile_status'] !== 'published'): ?> <span class="badge badge-warn">Draft</span><?php endif; ?><?php else: ?><span class="muted">none</span><?php endif; ?></td>
            <td class="small"><?= $author ? '<span class="muted">cannot sign in</span>' : (View::e(Format::date($u['last_login_at'], true)) ?: '<span class="muted">never</span>') . ($u['needs_password'] ? '<br><span class="badge badge-warn">No password yet</span>' : '') ?></td>
            <td class="actions">
                <a href="<?= View::e($base) ?>users/<?= (int) $u['id'] ?>/edit/">Edit</a>
                <?php if (!$self): ?><a class="btn-link danger" href="<?= View::e($base) ?>users/<?= (int) $u['id'] ?>/delete/">Delete</a><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
