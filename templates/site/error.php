<?php use App\Core\View; ?>
<div class="content">
<?php if ($placeholder): ?>
    <section class="error-page"><h1 class="page-title"><?= View::e($s['site_name']) ?></h1><p>Spletna stran bo kmalu na voljo.</p></section>
<?php else: ?>
    <section class="error-page">
        <p class="error-code" aria-hidden="true"><?= (int) $code ?></p>
        <h1 class="page-title"><?= $code === 410 ? 'Ta stran ne obstaja več' : 'Strani ni mogoče najti' ?></h1>
        <p><?= $code === 410 ? 'Vsebina je bila namenoma odstranjena.' : 'Povezava je morda zastarela ali pa je naslov napačno vpisan.' ?> Na domači strani boste našli vse naše storitve in kontakt.</p>
        <div class="hero-actions"><a class="btn btn-primary" href="/">Na domačo stran</a></div>
    </section>
<?php endif; ?>
</div>
