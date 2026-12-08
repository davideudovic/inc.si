<?php use App\Core\View; ?>
<article class="content">
    <?php if (!$heroH1): ?><h1 class="page-title"><?= View::e($item['title']) ?></h1><?php endif; ?>
    <?= $body ?>
</article>
