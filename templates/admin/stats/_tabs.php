<?php use App\Core\View; /** Statistics sub-pages. Expects $statsTab = overview | visitors. */ ?>
<nav class="tabs" aria-label="Statistics">
    <a href="<?= View::e($base) ?>stats/" class="<?= $statsTab === 'overview' ? 'is-active' : '' ?>" <?= $statsTab === 'overview' ? 'aria-current="page"' : '' ?>>Overview</a>
    <a href="<?= View::e($base) ?>stats/visitors/" class="<?= $statsTab === 'visitors' ? 'is-active' : '' ?>" <?= $statsTab === 'visitors' ? 'aria-current="page"' : '' ?>>Visitors</a>
</nav>
