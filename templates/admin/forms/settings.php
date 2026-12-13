<?php use App\Core\{View, Csrf};
$sel = fn($a, $b) => (string) $a === (string) $b ? 'selected' : ''; ?>
<div class="page-head"><h1>Form settings</h1></div>
<?php $cronLast = $s['cron_last_run'] ?? ''; if ($s['lead_webhook_url'] !== '' && (!$cronLast || strtotime($cronLast . ' UTC') < time() - 1800)): ?>
    <div class="alert-warn">The scheduler (<code>bin/cron.php</code>) has not run in the last 30 minutes, so failed sends to the central lead system are not retried. On the server: <code>*/5 * * * * php /path/to/bin/cron.php</code></div>
<?php endif; ?>
<form method="post" action="<?= View::e($base) ?>forms/settings/save" class="card settings-form">
    <?= Csrf::field() ?>
    <h2>Submissions</h2>
    <label class="field"><span>Send form submissions to</span><input type="text" name="form_recipients" value="<?= View::e($s['form_recipients']) ?>" placeholder="info@incrementum.si, prodaja@incrementum.si">
        <p class="help">One or more addresses, comma-separated. Replies go straight to the visitor (their email is set as reply-to).</p></label>
    <div class="grid-2">
        <label class="field"><span>After sending, show page</span>
            <select name="form_success_content_id">
                <option value="">- Stay on the page, show a thank-you message -</option>
                <?php foreach ($pages as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $sel($s['form_success_content_id'], $p['id']) ?>><?= View::e($p['title']) ?> (<?= View::e($p['path']) ?>)</option><?php endforeach; ?>
            </select>
            <p class="help">Tip: a thank-you page in "Skrite strani" (noindex) lets you track conversions in Analytics.</p></label>
        <label class="field"><span>Keep submissions for (days)</span><input type="number" name="form_retention_days" value="<?= (int) $s['form_retention_days'] ?>" min="30" max="3650">
            <p class="help">GDPR: older submissions are deleted automatically.</p></label>
    </div>
    <p class="help">Each form's follow-up (Make OR a thank-you e-mail from this site) is set per form in <a href="<?= View::e($base) ?>forms/forms/">Forms</a>.</p>

    <h2 id="lead-webhook">Central lead system</h2>
    <p class="help">Forms whose flow is "Central lead system (Make)" (see <a href="<?= View::e($base) ?>forms/forms/">Forms</a>) are sent there as JSON and get no e-mail from this site: first_name, last_name, email, phone, form_name ("inc.si-..."), form_id, ip, gdpr and gdpr_text (both carry the consent wording the visitor ticked, as text), gdpr_at, plus marketing_consent, marketing_consent_text, message, contact_method, page_url, submitted_at. Failed sends are retried automatically for 2 days; the status is shown in Submissions.</p>
    <label class="field"><span>Webhook URL</span><input type="url" name="lead_webhook_url" value="<?= View::e($s['lead_webhook_url']) ?>" placeholder="https://hook.eu1.make.com/..." autocomplete="off">
        <p class="help">Leave empty to turn sending off.</p></label>

    <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>
