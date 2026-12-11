<?php use App\Core\{View, Csrf};
use App\Cms\Forms;
$isNews = $f['form_key'] === Forms::NEWSLETTER; ?>
<div class="page-head">
    <h1><?= View::e($f['name']) ?></h1>
    <a class="btn btn-secondary" href="<?= View::e($base) ?>forms/forms/">Back to forms</a>
</div>

<form method="post" action="<?= View::e($base) ?>forms/forms/<?= (int) $f['id'] ?>/save" class="card settings-form">
    <?= Csrf::field() ?>
    <div class="grid-2">
        <label class="field"><span>Display name</span><input type="text" name="name" value="<?= View::e($f['name']) ?>" maxlength="120" required>
            <p class="help">Shown in Submissions, e-mail notifications and sent to the lead system as <code>form_name</code>.</p></label>
        <div class="field"><span>Form key</span><p class="mono"><?= View::e($f['form_key']) ?></p>
            <p class="help">In the page HTML: <code>data-form="<?= View::e($f['form_key']) ?>"</code>; sent as <code>form_id</code>.</p></div>
    </div>

    <h2>After a submission</h2>
    <p class="help">Every submission is stored in Submissions and e-mailed to the recipients in Forms &gt; Settings.</p>
    <label class="check"><input type="checkbox" name="lead_system" value="1" <?= $f['lead_system'] ? 'checked' : '' ?>> Send to the central lead system (Make)</label>
    <p class="help"><?= $webhookOn ? 'The central system handles follow-ups (e.g. sends the e-book). It needs first_name, email and phone, so use it for forms that ask for a phone number.' : 'Off until the webhook URL is set in Forms &gt; Settings.' ?></p>

    <label class="check"><input type="checkbox" name="thankyou_enabled" value="1" <?= $f['thankyou_enabled'] ? 'checked' : '' ?>> Send a thank-you e-mail to the visitor</label>
    <label class="field"><span>Subject</span><input type="text" name="thankyou_subject" value="<?= View::e($f['thankyou_subject']) ?>" maxlength="200"></label>
    <label class="field"><span>Text</span><textarea name="thankyou_body" rows="12"><?= View::e((string) $f['thankyou_body']) ?></textarea>
        <p class="help">Plain text. Placeholders: <?= View::e(implode(' ', Forms::PLACEHOLDERS)) ?> ({odjava} = unsubscribe link). Sent right after the form, from the sender in Settings &gt; Email.</p></label>

    <?php if ($isNews): ?>
    <h2>Newsletter form</h2>
    <label class="check"><input type="checkbox" name="show_footer" value="1" <?= ($options['show_footer'] ?? '1') === '1' ? 'checked' : '' ?>> Show at the top of the footer on every page</label>
    <label class="field"><span>Hide on</span><textarea name="hide_paths" rows="4" class="mono"><?= View::e((string) ($options['hide_paths'] ?? '')) ?></textarea>
        <p class="help">One path per line; <code>/novice/*</code> hides it on a whole section. Insert it in a page with <code>{{block:newsletter}}</code>.</p></label>
    <label class="field"><span>Markup</span><textarea name="markup" rows="16" class="mono" spellcheck="false"><?= View::e((string) $f['markup']) ?></textarea>
        <p class="help">Keep <code>&lt;form action="/obrazec" data-form="newsletter"&gt;</code>, the <code>email</code> field and the required <code>consent</code> checkbox. <code>data-success</code> is the thank-you text shown in place.</p></label>
    <?php endif; ?>

    <div class="form-actions">
        <button class="btn btn-secondary" name="test" value="1">Save and send test e-mail to me</button>
        <button class="btn btn-primary">Save form</button>
    </div>
</form>

<div class="card">
    <h2>How the form is built</h2>
    <p class="small">Used on:
        <?php if ($isNews): ?>footer of every page<?php endif; ?>
        <?php foreach ($usedOn as $i => $p): ?><?= $i || $isNews ? ', ' : '' ?><a href="<?= View::e($base) ?>content/<?= (int) $p['id'] ?>/edit/"><?= View::e($p['path'] ?: $p['title']) ?></a><?php endforeach; ?>
        <?php if (!$usedOn && !$isNews): ?><span class="muted">no page</span><?php endif; ?>
        <?= !$isNews ? '<span class="muted"> | the fields are edited in the page.</span>' : '' ?></p>
    <?php include __DIR__ . '/_structure.php'; ?>
</div>
