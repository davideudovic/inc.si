<?php use App\Core\View; ?>
<div class="content">
    <header class="section-head" style="margin-bottom:var(--inc-space-6)">
        <h1 class="page-title"><?= View::e($category['name']) ?></h1>
        <?php if ($category['description']): ?><p><?= View::e($category['description']) ?></p><?php endif; ?>
    </header>
    <?php if (!$authors): ?>
        <div class="empty-state"><strong>Ni še avtorjev</strong>Profili bodo kmalu na voljo.</div>
    <?php else: ?>
    <ul class="author-grid">
        <?php foreach ($authors as $av): $n = (int) $av['items']; ?>
        <li class="author-card">
            <?php $avSize = 'lg'; include __DIR__ . '/partials/author-avatar.php'; ?>
            <h2><a href="<?= View::e($av['path']) ?>"><?= View::e($av['name']) ?></a></h2>
            <?php if ($av['job_title']): ?><p class="author-role"><?= View::e($av['job_title']) ?></p><?php endif; ?>
            <?php if ($av['bio']): ?><p><?= View::e($av['bio']) ?></p><?php endif; ?>
            <?php if ($n): ?><p class="author-count"><?= $n ?> <?= match (true) { $n % 100 === 1 => 'objava', $n % 100 === 2 => 'objavi', in_array($n % 100, [3, 4], true) => 'objave', default => 'objav' } ?></p><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
