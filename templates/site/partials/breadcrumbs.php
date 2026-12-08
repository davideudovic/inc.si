<?php use App\Core\View; ?>
<nav class="breadcrumbs" aria-label="Drobtinice">
    <ol>
        <?php foreach ($crumbs as [$name, $href]): ?>
            <li><?php if ($href): ?><a href="<?= View::e($href) ?>"><?= View::e($name) ?></a><?php else: ?><span aria-current="page"><?= View::e($name) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
    </ol>
</nav>
