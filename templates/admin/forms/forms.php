<?php use App\Core\{View, Format};
use App\Cms\Forms;
/** Forms → Forms: every public form, collapsed; a click opens its fields, pages and follow-up flow. */
$flows = [
    Forms::FLOW_MAKE => ['Central lead system (Make)', 'badge-success'],
    Forms::FLOW_EMAIL => ['Thank-you e-mail from this site', 'badge-brand'],
    Forms::FLOW_NONE => ['Stored only', 'badge-muted'],
]; ?>
<div class="page-head"><h1>Forms</h1></div>
<p class="muted">Every form on the site. Each one has exactly one follow-up flow: the central lead system (Make), which sends all e-mails to the visitor, OR a thank-you e-mail from this site, OR nothing. Every submission is also stored and e-mailed to the team. Click a form for its fields and pages.</p>
<?php if (!$webhookOn): ?><div class="alert-warn">The central lead system is off: add the webhook URL in <a href="<?= View::e($base) ?>forms/settings/">Forms &gt; Settings</a>. Forms set to Make are only stored until then.</div><?php endif; ?>

<?php foreach ($items as $f): $isNews = $f['form_key'] === Forms::NEWSLETTER; [$flowLabel, $flowClass] = $flows[Forms::flow($f)]; ?>
<details class="card form-item">
    <summary>
        <strong><?= View::e($f['name']) ?></strong>
        <span class="badge <?= $flowClass ?>"><?= View::e($flowLabel) ?></span>
        <span class="form-item-meta"><?= Format::number((int) $f['total']) ?> submission(s)<?= $f['last'] ? ', last ' . View::e(Format::date($f['last'])) : '' ?></span>
    </summary>
    <div class="form-item-body">
        <div class="card-head" style="margin-top:12px">
            <p class="small muted mono" style="margin:0">data-form="<?= View::e($f['form_key']) ?>"</p>
            <span>
                <a class="btn btn-sm btn-secondary" href="<?= View::e($base) ?>forms/?form=<?= View::e(urlencode($f['form_key'])) ?>">View submissions</a>
                <a class="btn btn-sm btn-primary" href="<?= View::e($base) ?>forms/forms/<?= (int) $f['id'] ?>/">Edit form</a>
            </span>
        </div>
        <p class="small">Used on:
            <?php if ($isNews): ?>footer of every page (markup edited here)<?php endif; ?>
            <?php foreach ($f['used_on'] as $i => $p): ?><?= $i || $isNews ? ', ' : '' ?><a href="<?= View::e($base) ?>content/<?= (int) $p['id'] ?>/edit/"><?= View::e($p['path'] ?: $p['title']) ?></a><?= $p['status'] !== 'published' ? ' <span class="muted">(' . View::e($p['status']) . ')</span>' : '' ?><?php endforeach; ?>
            <?php if (!$f['used_on'] && !$isNews): ?><span class="muted">no page</span><?php endif; ?>
        </p>
        <?php $structure = $f['structure']; include __DIR__ . '/_structure.php'; ?>
    </div>
</details>
<?php endforeach; ?>

<div class="card">
    <h2>Adding a form</h2>
    <p class="small">Put a form in any page: <code>&lt;form class="form" action="/obrazec" data-form="new-key"&gt;</code> with an <code>email</code> and/or <code>telefon</code> field and the required <code>consent</code> checkbox (see Design system → Forms). It appears here after the first submission, named "<?= View::e(Forms::PREFIX) ?>new-key" until you rename it.</p>
</div>
