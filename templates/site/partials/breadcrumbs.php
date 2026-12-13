<?php use App\Core\View;
/** Trail to the parent page: the current page is the H1 below, so it is not repeated (BreadcrumbList JSON-LD keeps it).
 *  A trail of only "Domov" is not shown. */
$trail = array_values(array_filter($crumbs, fn($c) => !empty($c[1])));
if (count($trail) < 2) return; ?>
<nav class="breadcrumbs" aria-label="Drobtinice">
    <ol>
        <?php foreach ($trail as [$name, $href]): ?>
            <li><a href="<?= View::e($href) ?>"><?= View::e($name) ?></a></li>
        <?php endforeach; ?>
    </ol>
</nav>
