<?php use App\Core\{View, Csrf, Format}; use App\Cms\Automations;
$split = function (int $m): array {
    return $m === 0 ? [0, 'minutes'] : ($m % 1440 === 0 ? [$m / 1440, 'days'] : ($m % 60 === 0 ? [$m / 60, 'hours'] : [$m, 'minutes']));
};
$stopOn = Automations::stopForms($a);
$total = count($steps);
?>
<div class="page-head">
    <h1><?= $a['id'] ? 'Edit automation' : 'New automation' ?></h1>
    <a class="btn btn-secondary" href="<?= View::e($base) ?>forms/automations/">Back to automations</a>
</div>

<form method="post" action="<?= View::e($base) ?>forms/automations/save" class="card narrow">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= View::e((string) $a['id']) ?>">
    <button class="default-submit" name="op" value="save" tabindex="-1" aria-hidden="true">Save automation</button><?php /* Enter in a field saves instead of pressing the first step button */ ?>
    <div class="grid-2">
        <label class="field"><span>Name (internal)</span><input type="text" name="name" maxlength="120" required value="<?= View::e($a['name']) ?>" placeholder="E-knjiga: povezava in nadaljevanja"></label>
        <label class="field"><span>Starts when this form is sent</span>
            <select name="form_key" required>
                <option value="">Choose a form</option>
                <?php foreach ($types as $t): ?><option value="<?= View::e($t['form_key']) ?>" <?= $t['form_key'] === $a['form_key'] ? 'selected' : '' ?>><?= View::e($t['name']) ?></option><?php endforeach; ?>
            </select></label>
    </div>
    <div class="grid-2">
        <div class="field"><span>Status</span>
            <label class="check"><input type="checkbox" name="is_active" value="1" <?= $a['is_active'] ? 'checked' : '' ?>> Active (switching it off also stops e-mails already planned)</label>
        </div>
        <div class="field"><span>Stop the sequence for a person who also sends</span>
            <?php foreach ($types as $t): if ($t['form_key'] === $a['form_key']) continue; ?>
                <label class="check"><input type="checkbox" name="stop_on_forms[]" value="<?= View::e($t['form_key']) ?>" <?= in_array($t['form_key'], $stopOn, true) ? 'checked' : '' ?>> <?= View::e($t['name']) ?></label>
            <?php endforeach; ?>
            <p class="help">Matched by e-mail address: a sign-up up to 90 days before or any time during the sequence ends it. Unsubscribing always ends it.</p>
        </div>
    </div>

    <h2 class="seq-title">E-mails in this sequence</h2>
    <p class="help">E-mail 1 waits after the form is sent, every next e-mail waits after the previous one. E-mails after the first are follow-ups: they only go to people with marketing consent and always carry an unsubscribe link.
        Placeholders: <?php foreach (Automations::PLACEHOLDERS as $p): ?><code><?= $p ?></code> <?php endforeach; ?> <code>{odjava}</code> is the unsubscribe link, <code>{prenos}</code> the download links of the chosen files (files are never attached).</p>

    <?php foreach ($steps as $i => $st): [$dv, $du] = $split((int) $st['delay_minutes']); $n = $i + 1; $sid = (int) ($st['id'] ?? 0); $sel = array_filter(array_map('intval', explode(',', (string) $st['attachment_media_ids']))); ?>
    <fieldset class="seq-step" id="step-<?= $n ?>">
        <legend>E-mail <?= $n ?><?= $sid ? '' : ' <span class="badge badge-muted">New, not saved yet</span>' ?></legend>
        <input type="hidden" name="steps[<?= $i ?>][id]" value="<?= $sid ?: '' ?>">
        <?php if ($sid && isset($stats[$sid])): $s = $stats[$sid]; ?>
            <p class="small muted">Sent <?= Format::number((int) $s['sent']) ?> · planned <?= Format::number((int) $s['pending']) ?> · skipped <?= Format::number((int) $s['skipped']) ?><?= (int) $s['failed'] ? ' · <strong>failed ' . (int) $s['failed'] . '</strong>' : '' ?></p>
        <?php endif; ?>
        <div class="grid-2">
            <div class="field"><span>Send</span>
                <div class="delay-row">
                    <input type="number" name="steps[<?= $i ?>][delay_value]" min="0" max="365" value="<?= (int) $dv ?>" aria-label="Delay of e-mail <?= $n ?>">
                    <select name="steps[<?= $i ?>][delay_unit]" aria-label="Unit">
                        <?php foreach (['minutes' => 'minutes', 'hours' => 'hours', 'days' => 'days'] as $k => $l): ?><option value="<?= $k ?>" <?= $du === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                    </select>
                    <span class="small"><?= $i === 0 ? 'after the form is sent' : 'after e-mail ' . $i ?></span>
                </div>
                <?php if ($i === 0): ?><p class="help">0 = immediately (e.g. the e-book link).</p><?php endif; ?>
            </div>
            <div class="field"><span>Who gets it</span>
                <?php if ($i === 0): ?>
                    <label class="check"><input type="checkbox" name="steps[0][requires_marketing]" value="1" <?= $st['requires_marketing'] ? 'checked' : '' ?>> Only with marketing consent (adds an unsubscribe link)</label>
                <?php else: ?>
                    <input type="hidden" name="steps[<?= $i ?>][requires_marketing]" value="1">
                    <p class="small">Only people with marketing consent (follow-up).</p>
                <?php endif; ?>
            </div>
        </div>
        <label class="field"><span>Subject</span><input type="text" name="steps[<?= $i ?>][subject]" maxlength="200" value="<?= View::e($st['subject']) ?>"></label>
        <label class="field"><span>Message (plain text)</span><textarea name="steps[<?= $i ?>][body]" rows="12"><?= View::e($st['body']) ?></textarea></label>
        <div class="field"><span>Files to send as download links (PDFs from Media, max 5)</span>
            <div class="attach-list">
                <?php if (!$media): ?><p class="muted small">No PDFs yet. Upload the PDF in Media first.</p><?php endif; ?>
                <?php foreach ($media as $f): ?>
                    <label class="check"><input type="checkbox" name="steps[<?= $i ?>][files][]" value="<?= (int) $f['id'] ?>" <?= in_array((int) $f['id'], $sel, true) ? 'checked' : '' ?>>
                        <span><?= View::e($f['title'] ?: $f['original_name']) ?> <span class="muted small">(<?= View::e($f['original_name']) ?>, <?= Format::bytes((int) $f['size']) ?>)</span></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="seq-actions">
            <?php if ($total > 1): ?><button class="btn btn-sm btn-danger" name="op" value="remove:<?= $i ?>" data-confirm-click="Remove e-mail <?= $n ?> from the sequence? Planned sends of it are skipped; the send log stays.">Remove e-mail <?= $n ?></button><?php endif; ?>
            <?php if ($i > 0): ?><button class="btn btn-sm btn-secondary" name="op" value="up:<?= $i ?>">Move e-mail <?= $n ?> up</button><?php endif; ?>
            <button class="btn btn-sm btn-secondary" name="op" value="test:<?= $i ?>">Save and send test of e-mail <?= $n ?></button>
        </div>
    </fieldset>
    <?php endforeach; ?>

    <div class="form-actions">
        <?php if ($total < Automations::MAX_STEPS): ?><button class="btn btn-secondary" name="op" value="add">Add e-mail to sequence</button><?php endif; ?>
        <button class="btn btn-primary" name="op" value="save">Save automation</button>
    </div>
    <p class="help">Tests go to your account address (<?= View::e((string) ($user['email'] ?? '')) ?>) with sample data (Ana Novak).</p>
</form>

<?php if ($a['id']): ?>
<div class="card narrow">
    <h2>Delete automation</h2>
    <p class="muted small">Deletes the sequence, all its e-mails and the send log. Planned e-mails will not go out. To pause it, switch it off instead.</p>
    <form method="post" action="<?= View::e($base) ?>forms/automations/<?= (int) $a['id'] ?>/delete"><?= Csrf::field() ?><button class="btn btn-danger" data-confirm-click="Delete this automation, its e-mails and send log? Planned e-mails will not go out.">Delete automation</button></form>
</div>
<?php endif; ?>
