<?php /** System message page (SiteController::message), e.g. /odjava. $html is built by the caller and already escaped. */ use App\Core\View; ?>
<div class="content">
    <section class="error-page">
        <h1 class="page-title"><?= View::e($heading) ?></h1>
        <?= $html ?>
    </section>
</div>
