<?php if ($pages > 1): $qs = $_GET; ?>
<nav class="pagination">
    <?php for ($p = 1; $p <= $pages; $p++): $qs['page'] = $p; ?>
        <a href="?<?= \App\Core\View::e(http_build_query($qs)) ?>" class="<?= $p === $page ? 'is-active' : '' ?>"><?= $p ?></a>
    <?php endfor; ?>
</nav>
<?php endif; ?>
