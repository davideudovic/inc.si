<?php use App\Core\{View, Csrf, Format};
$current = $filters['form'];
$currentName = '';
foreach ($types as $t) { if ($t['form_key'] === $current) $currentName = $t['name']; }
$all = array_sum(array_column($types, 'total'));
$qs = fn(array $over) => '?' . http_build_query(array_filter($over + $filters, fn($v) => $v !== '' && $v !== null));
$mailBadge = ['sent' => ['badge-success', 'E-mail sent'], 'pending' => ['badge-warn', 'E-mail planned'], 'failed' => ['badge-danger', 'E-mail failed'], 'skipped' => ['badge-muted', 'E-mail skipped']];
?>
<div class="page-head">
    <h1>Forms<?= $currentName ? ': ' . View::e($currentName) : '' ?></h1>
    <a class="btn btn-secondary" href="<?= View::e($base) ?>forms/export.csv<?= View::e($qs([])) ?>">Export CSV (<?= Format::number($total) ?>)</a>
</div>

<div class="stats-row">
    <a class="stat<?= $current === '' ? ' is-active' : '' ?>" href="?"><strong><?= Format::number($all) ?></strong><span>All submissions</span></a>
    <?php foreach ($types as $t): ?>
        <a class="stat<?= $current === $t['form_key'] ? ' is-active' : '' ?>" href="?form=<?= View::e(urlencode($t['form_key'])) ?>">
            <strong><?= Format::number((int) $t['total']) ?></strong><span><?= View::e($t['name']) ?></span>
            <?php if ($t['last']): ?><small class="muted">Last: <?= View::e(Format::date($t['last'])) ?></small><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<form class="filters" method="get">
    <input type="hidden" name="form" value="<?= View::e($current) ?>">
    <input type="search" name="q" value="<?= View::e($filters['q']) ?>" placeholder="Search name, e-mail, phone">
    <label class="check inline">From <input type="date" name="from" value="<?= View::e($filters['from']) ?>"></label>
    <label class="check inline">To <input type="date" name="to" value="<?= View::e($filters['to']) ?>"></label>
    <label class="check inline"><input type="checkbox" name="spam" value="1" <?= $filters['spam'] === '1' ? 'checked' : '' ?> data-autosubmit> Show spam</label>
    <button class="btn btn-secondary">Apply filter</button>
</form>

<?php if (!$rows): ?>
    <div class="empty">No submissions<?= $currentName ? ' for ' . View::e($currentName) : '' ?> yet.</div>
<?php else: ?>
<form method="post" action="<?= View::e($base) ?>forms/bulk">
    <?= Csrf::field() ?>
    <input type="hidden" name="form" value="<?= View::e($current) ?>">
    <div class="bulk-bar">
        <select name="action"><option value="delete">Delete</option></select>
        <button class="btn btn-sm btn-secondary" data-confirm-click="Delete the selected submissions? Personal data is removed for good.">Apply to selected</button>
        <span class="muted small"><?= Format::number($total) ?> submission(s)</span>
    </div>
    <table class="table">
        <thead><tr>
            <th class="w-check"><input type="checkbox" data-check-all></th><th>Date</th><?php if ($current === ''): ?><th>Form</th><?php endif; ?>
            <?php foreach ($columns as $label): ?><th><?= View::e($label) ?></th><?php endforeach; ?><th>Automation</th><th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $d = json_decode((string) $r['data'], true) ?: []; ?>
            <tr>
                <td><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
                <td class="small nowrap"><?= View::e(Format::date($r['created_at'], true)) ?></td>
                <?php if ($current === ''): ?><td><span class="badge"><?= View::e($r['form_name'] ?: $r['form']) ?></span></td><?php endif; ?>
                <?php foreach (array_keys($columns) as $k): $v = (string) ($d[$k] ?? ''); ?>
                    <td class="small break"><?= $k === 'obvescanje' ? ($v === 'da' ? 'Yes' : '<span class="muted">No</span>') : View::e($v !== '' ? $v : '-') ?></td>
                <?php endforeach; ?>
                <td class="small">
                    <?php foreach (array_count_values(array_filter(explode(',', (string) $r['mails']))) as $st => $n): [$cls, $lbl] = $mailBadge[$st]; ?>
                        <span class="badge <?= $cls ?>"><?= $lbl ?><?= $n > 1 ? " ×{$n}" : '' ?></span>
                    <?php endforeach; ?>
                    <?php if ($r['mail_status'] === 'failed'): ?><span class="badge badge-danger" title="<?= View::e($r['mail_error']) ?>">Notification failed</span><?php endif; ?>
                    <?php if (($r['webhook_status'] ?? null) === 'sent'): ?><span class="badge badge-success" title="Sent to the central lead system">Lead system</span><?php elseif (($r['webhook_status'] ?? null) === 'failed'): ?><span class="badge badge-danger" title="<?= View::e((string) $r['webhook_error']) ?>">Lead system failed</span><?php endif; ?>
                </td>
                <td class="actions"><a href="<?= View::e($base) ?>forms/<?= (int) $r['id'] ?>/">View details</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</form>
<?php include __DIR__ . '/../partials/pagination.php'; ?>
<?php endif; ?>

<?php if ($current !== ''): ?>
<form method="post" action="<?= View::e($base) ?>forms/type" class="card narrow form-rename">
    <?= Csrf::field() ?>
    <input type="hidden" name="form_key" value="<?= View::e($current) ?>">
    <label class="field"><span>Display name of this form</span><input type="text" name="name" value="<?= View::e($currentName) ?>" maxlength="120" required></label>
    <p class="help">Form key in the page HTML: <code>data-form="<?= View::e($current) ?>"</code>. Automated e-mails: <a href="<?= View::e($base) ?>forms/automations/">E-mail automations</a>.</p>
    <button class="btn btn-primary">Save form name</button>
</form>
<?php endif; ?>
