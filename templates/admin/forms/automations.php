<?php use App\Core\{View, Csrf, Format};
$stale = !$cronLast || strtotime($cronLast . ' UTC') < time() - 1800;
$delay = function (int $m): string {
    if ($m === 0) return 'immediately';
    if ($m % 1440 === 0) return '+' . ($m / 1440) . ' d';
    if ($m % 60 === 0) return '+' . ($m / 60) . ' h';
    return "+{$m} min";
};
?>
<div class="page-head">
    <h1>E-mail automations</h1>
    <a class="btn btn-primary" href="<?= View::e($base) ?>forms/automations/new/">Add automation</a>
</div>
<p class="muted">Sequences of e-mails that go out automatically after someone sends a form, e.g. the e-book download link right away, then follow-ups a few days apart (only to people who agreed to receive news). Each delay counts from the previous e-mail.</p>

<?php if ($stale): ?>
    <div class="alert-warn">The scheduler (<code>bin/cron.php</code>) has not run in the last 30 minutes<?= $cronLast ? ' (last: ' . View::e(Format::date($cronLast, true)) . ')' : '' ?>. Immediate e-mails still go out, delayed ones wait until it runs or until someone opens this page. On the server add: <code>*/5 * * * * php /path/to/bin/cron.php</code></div>
<?php endif; ?>

<?php if (!$list): ?>
    <div class="empty">No automations yet.</div>
<?php else: ?>
<table class="table">
    <thead><tr><th>Name</th><th>Form</th><th>Sequence</th><th>Stops when</th><th>Sent</th><th>Planned</th><th>Failed</th><th>Skipped</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $a): ?>
        <tr>
            <td><strong><?= View::e($a['name']) ?></strong><br><span class="small muted"><?= View::e((string) $a['first_subject']) ?></span></td>
            <td class="small"><a href="<?= View::e($base) ?>forms/?form=<?= View::e(urlencode($a['form_key'])) ?>"><?= View::e($a['form_name'] ?: $a['form_key']) ?></a></td>
            <?php $ds = array_map('intval', array_filter(explode(',', (string) $a['delays']), 'strlen')); ?>
            <td class="small"><?= count($ds) ?> e-mail<?= count($ds) === 1 ? '' : 's' ?>: <?= View::e(implode(' → ', array_map($delay, $ds))) ?></td>
            <td class="small"><?= View::e(implode(', ', array_map(fn($k) => $forms[$k] ?? $k, \App\Cms\Automations::stopForms($a))) ?: 'only unsubscribe') ?></td>
            <td><?= Format::number((int) $a['sent']) ?></td>
            <td><?= Format::number((int) $a['pending']) ?></td>
            <td><?= (int) $a['failed'] ? '<span class="badge badge-danger">' . (int) $a['failed'] . '</span>' : '0' ?></td>
            <td><?= Format::number((int) $a['skipped']) ?></td>
            <td><?= $a['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-muted">Off</span>' ?></td>
            <td class="actions"><a href="<?= View::e($base) ?>forms/automations/<?= (int) $a['id'] ?>/edit/">Edit automation</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<form method="post" action="<?= View::e($base) ?>forms/automations/run" class="form-rename">
    <?= Csrf::field() ?>
    <button class="btn btn-secondary">Send due e-mails now</button>
    <span class="small muted">Unsubscribed addresses: <?= Format::number($unsubscribes) ?></span>
</form>
