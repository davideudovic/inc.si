<?php use App\Core\{View, Format}; ?>
<div class="page-head">
    <h1>Templates</h1>
    <a class="btn btn-primary" href="<?= View::e($base) ?>templates/new/">New template</a>
</div>
<p class="muted">Reusable parts shown on every page. Custom templates can be embedded in content with <code>{{template:key}}</code>.</p>
<table class="table">
    <thead><tr><th>Name</th><th>Key</th><th>Status</th><th>Updated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $t): ?>
        <tr>
            <td><a class="strong" href="<?= View::e($base) ?>templates/<?= (int) $t['id'] ?>/edit/"><?= View::e($t['name']) ?></a>
                <?php if ($t['is_system']): ?><span class="badge badge-muted">Built-in</span><?php endif; ?></td>
            <td class="mono small"><?= View::e($t['tkey']) ?></td>
            <td><span class="badge <?= $t['is_active'] ? 'badge-success' : '' ?>"><?= $t['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td class="small"><?= View::e(Format::date($t['updated_at'], true)) ?></td>
            <td class="actions"><a href="<?= View::e($base) ?>templates/<?= (int) $t['id'] ?>/edit/">Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
