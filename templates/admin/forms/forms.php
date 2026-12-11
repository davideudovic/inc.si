<?php use App\Core\{View, Format};
/** Forms → Forms: what each public form asks and what happens after it is sent. */ ?>
<div class="page-head"><h1>Forms</h1></div>
<p class="muted">Every form on the site: its fields, the pages it is on and what happens after someone sends it. Follow-up e-mails (e-books, sequences) are sent by the central lead system (Make); here you only choose which forms go there and the optional thank-you e-mail.</p>
<?php if (!$webhookOn): ?><div class="alert-warn">The central lead system is off: add the webhook URL in <a href="<?= View::e($base) ?>forms/settings/">Forms &gt; Settings</a>.</div><?php endif; ?>

<?php foreach ($items as $f): ?>
<div class="card">
    <div class="card-head">
        <h2><?= View::e($f['name']) ?> <span class="muted small mono">data-form="<?= View::e($f['form_key']) ?>"</span></h2>
        <a class="btn btn-sm btn-primary" href="<?= View::e($base) ?>forms/forms/<?= (int) $f['id'] ?>/">Edit form</a>
    </div>
    <p class="small">
        <?= $f['lead_system'] ? '<span class="badge badge-success">Sent to the central lead system</span>' : '<span class="badge badge-muted">Not sent to the central lead system</span>' ?>
        <?= $f['thankyou_enabled'] ? '<span class="badge badge-success">Thank-you e-mail</span>' : '<span class="badge badge-muted">No thank-you e-mail</span>' ?>
        <a href="<?= View::e($base) ?>forms/?form=<?= View::e(urlencode($f['form_key'])) ?>"><?= Format::number((int) $f['total']) ?> submission(s)</a><?= $f['last'] ? ', last ' . View::e(Format::date($f['last'])) : '' ?>
    </p>
    <p class="small">Used on:
        <?php if ($f['form_key'] === \App\Cms\Forms::NEWSLETTER): ?>footer of every page (markup edited here)<?php endif; ?>
        <?php foreach ($f['used_on'] as $i => $p): ?><?= $i || $f['form_key'] === \App\Cms\Forms::NEWSLETTER ? ', ' : '' ?><a href="<?= View::e($base) ?>content/<?= (int) $p['id'] ?>/edit/"><?= View::e($p['path'] ?: $p['title']) ?></a><?= $p['status'] !== 'published' ? ' <span class="muted">(' . View::e($p['status']) . ')</span>' : '' ?><?php endforeach; ?>
        <?php if (!$f['used_on'] && $f['form_key'] !== \App\Cms\Forms::NEWSLETTER): ?><span class="muted">no page</span><?php endif; ?>
    </p>
    <?php $structure = $f['structure']; include __DIR__ . '/_structure.php'; ?>
</div>
<?php endforeach; ?>

<div class="card">
    <h2>Adding a form</h2>
    <p class="small">Put a form in any page: <code>&lt;form class="form" action="/obrazec" data-form="new-key"&gt;</code> with an <code>email</code> and/or <code>telefon</code> field and the required <code>consent</code> checkbox (see Design system → Forms). It appears here after the first submission.</p>
</div>
