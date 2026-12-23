<?php use App\Core\View; ?>
<div class="page-head">
    <h1>Categories</h1>
    <a class="btn btn-primary" href="<?= View::e($base) ?>categories/new/">New category</a>
</div>
<p class="muted">Categories group content and decide its URL prefix and how search engines treat it.</p>
<table class="table">
    <thead><tr><th>Name</th><th>URL pattern</th><th>Search engines</th><th>Sitemap</th><th>Items</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $c): ?>
        <tr>
            <td><a class="strong" href="<?= View::e($base) ?>categories/<?= (int) $c['id'] ?>/edit/"><?= View::e($c['name']) ?></a>
                <div class="muted small"><?= View::e($c['description']) ?></div></td>
            <td class="mono small">/<?= View::e($c['url_prefix'] !== '' ? $c['url_prefix'] . '/' : '') ?>{slug}</td>
            <td><?= $c['noindex'] ? '<span class="badge badge-muted">noindex</span>' : '<span class="badge badge-success">index</span>' ?><?= $c['is_testing'] ? ' <span class="badge badge-muted">password</span>' : '' ?></td>
            <td><?= $c['in_sitemap'] ? 'Yes' : 'No' ?></td>
            <td><a href="<?= View::e($base) ?>content/?category=<?= (int) $c['id'] ?>"><?= (int) $c['items'] ?></a></td>
            <td class="actions"><a href="<?= View::e($base) ?>categories/<?= (int) $c['id'] ?>/edit/">Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
