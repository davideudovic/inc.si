<?php use App\Core\View; ?>
<div class="content">
    <header class="section-head" style="margin-bottom:var(--inc-space-6)">
        <h1 class="page-title"><?= View::e($category['name']) ?></h1>
        <?php if ($category['description']): ?><p><?= View::e($category['description']) ?></p><?php endif; ?>
    </header>
    <?php if (!empty($filters)): ?>
    <nav class="filter-tabs" aria-label="Vrsta objav">
        <?php foreach ($filters as [$fl, $fh, $fa]): ?><a href="<?= View::e($fh) ?>"<?= $fa ? ' aria-current="page"' : '' ?>><?= View::e($fl) ?></a><?php endforeach; ?>
    </nav>
    <?php endif; ?>
</div>
<?php if (!$posts): ?>
    <div class="empty-state"><strong>Ni še objav</strong>Prve vsebine bodo kmalu na voljo.</div>
<?php else: ?>
    <div class="post-grid"><?php foreach ($posts as $p) include __DIR__ . '/partials/post-card.php'; ?></div>
    <?php include __DIR__ . '/partials/pagination.php'; ?>
<?php endif; ?>
