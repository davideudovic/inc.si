<?php use App\Core\{View, Csrf, Format};
$labels = ['ime' => 'Ime', 'priimek' => 'Priimek', 'email' => 'E-pošta', 'telefon' => 'Telefon', 'obvescanje' => 'Obveščanje (marketing consent)', 'consent' => 'GDPR consent', 'gdpr_text' => 'gdpr_text (consent wording as ticked)', 'marketing_consent_text' => 'marketing_consent_text'];
?>
<div class="page-head">
    <h1>Submission #<?= (int) $row['id'] ?></h1>
    <a class="btn btn-secondary" href="<?= View::e($base) ?>forms/?form=<?= View::e(urlencode($row['form'])) ?>">Back to <?= View::e($row['form_name']) ?></a>
</div>

<div class="card narrow">
    <dl class="kv">
        <dt>Form</dt><dd><?= View::e($row['form_name']) ?></dd>
        <dt>Received</dt><dd><?= View::e(Format::date($row['created_at'], true)) ?></dd>
        <?php foreach ($fields as $k => $v): ?>
            <dt><?= View::e($labels[$k] ?? $k) ?></dt>
            <dd><?php if ($k === 'email'): ?><a href="mailto:<?= View::e($v) ?>"><?= View::e($v) ?></a><?php elseif ($k === 'telefon'): ?><a href="tel:<?= View::e(preg_replace('/[^\d+]/', '', (string) $v)) ?>"><?= View::e($v) ?></a><?php else: ?><?= nl2br(View::e(is_array($v) ? implode(', ', $v) : (string) $v)) ?><?php endif; ?></dd>
        <?php endforeach; ?>
        <?php if ($unsubscribed): ?><dt>Unsubscribed</dt><dd><span class="badge badge-warn">Yes, <?= View::e(Format::date($unsubscribed, true)) ?></span></dd><?php endif; ?>
        <dt>Page</dt><dd class="small break"><?= View::e($row['page'] ?: '-') ?></dd>
        <dt>Team notification</dt><dd><?= $row['mail_status'] === 'sent' ? '<span class="badge badge-success">Sent</span>' : ($row['mail_status'] === 'spam' ? '<span class="badge badge-muted">Spam (not sent)</span>' : '<span class="badge badge-danger">Failed</span> <span class="small">' . View::e($row['mail_error']) . '</span>') ?></dd>
        <?php if ($row['webhook_status'] !== null): ?><dt>Central lead system</dt><dd><?= $row['webhook_status'] === 'sent' ? '<span class="badge badge-success">Sent</span>' : '<span class="badge badge-danger">Not accepted yet</span> <span class="small">' . View::e((string) $row['webhook_error']) . ' (' . (int) $row['webhook_tries'] . ' tries)</span>' ?></dd><?php endif; ?>
        <dt>IP / browser</dt><dd class="small muted break"><?= View::e($row['ip']) ?> | <?= View::e($row['user_agent']) ?></dd>
    </dl>
</div>

<form method="post" action="<?= View::e($base) ?>forms/<?= (int) $row['id'] ?>/delete" class="form-rename">
    <?= Csrf::field() ?>
    <button class="btn btn-danger" data-confirm-click="Delete this submission? Personal data is removed for good.">Delete submission</button>
</form>
