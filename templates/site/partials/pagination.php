<?php use App\Core\View;
/** Expects $page, $pages, $base (URL without stran; may already have a query, e.g. /objave?vrsta=novice). */
$sep = str_contains($base, '?') ? '&' : '?';
if ($pages > 1): ?>
<nav class="pagination" aria-label="Strani">
    <?php for ($i = 1; $i <= $pages; $i++): $href = $base . ($i > 1 ? "{$sep}stran={$i}" : ''); ?>
        <?php if ($i === $page): ?><span aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= View::e($href) ?>" aria-label="Stran <?= $i ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</nav>
<?php endif;
