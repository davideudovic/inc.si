<?php use App\Core\{View, Csrf};
$sel = fn($a, $b) => (string) $a === (string) $b ? 'selected' : ''; ?>
<div class="page-head"><h1>Form settings</h1></div>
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
    <label class="check"><input type="checkbox" name="form_send_confirmation" value="1" <?= $s['form_send_confirmation'] === '1' ? 'checked' : '' ?>> Send a confirmation email to the visitor</label>
    <label class="field"><span>Confirmation text</span><textarea name="form_confirmation_text" rows="5"><?= View::e($s['form_confirmation_text']) ?></textarea></label>

    <h2 id="lead-webhook">Central lead system</h2>
    <p class="help">Submissions of the forms below are also sent to the central lead system (Make webhook) as JSON: first_name, last_name, email, phone, form_name, form_id, ip, gdpr, plus marketing_consent, message, contact_method, page_url, submitted_at. Failed sends are retried automatically for 2 days; the status is shown in Forms.</p>
    <div class="grid-2">
        <label class="field"><span>Webhook URL</span><input type="url" name="lead_webhook_url" value="<?= View::e($s['lead_webhook_url']) ?>" placeholder="https://hook.eu1.make.com/..." autocomplete="off">
            <p class="help">Leave empty to turn sending off.</p></label>
        <label class="field"><span>Forms to send</span><input type="text" name="lead_webhook_forms" value="<?= View::e($s['lead_webhook_forms']) ?>" placeholder="posvet">
            <p class="help">Form keys, comma-separated (posvet, eknjiga-od-zlata-do-bitcoina ...). Keys are listed in Forms.</p></label>
    </div>

    <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>
