<?php use App\Core\{View, Csrf, Format}; ?>
<div class="page-head">
    <h1>API log</h1>
    <form method="get" class="actions">
        <select name="key" aria-label="Filter by key">
            <option value="">All keys</option>
            <?php foreach ($keys as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $keyFilter === (int) $k['id'] ? 'selected' : '' ?>><?= View::e($k['name']) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-secondary">Show requests</button>
    </form>
</div>
<p class="muted">Every request from an assistant (last 300). For each change to an article, page or e-mail automation the version before it is kept: <strong>Restore previous version</strong> puts it back, and the replaced version is logged again, so a restore can be undone too.</p>
<?php if (!$rows): ?>
    <div class="empty">No requests yet.</div>
<?php else: ?>
<table class="table">
    <thead><tr><th>Time</th><th>Key</th><th>Request</th><th>Result</th><th>What happened</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $ok = $r['status'] < 400; ?>
        <tr>
            <td class="small nowrap"><?= View::e(Format::date($r['created_at'], true)) ?></td>
            <td class="small"><?= View::e($r['key_name'] ?? ($r['method'] === 'ADMIN' ? 'Admin' : '-')) ?></td>
            <td class="small mono"><?= View::e($r['method'] . ' ' . $r['path']) ?></td>
            <td><span class="badge <?= $ok ? 'badge-success' : 'badge-danger' ?>"><?= (int) $r['status'] ?></span></td>
            <td class="small"><?= View::e((string) $r['summary']) ?>
                <?php if ($r['content_id']): ?><br><a href="<?= View::e($base) ?>content/<?= (int) $r['content_id'] ?>/edit/">Open “<?= View::e((string) $r['content_title']) ?>” in the editor</a><?php endif; ?>
                <?php if ($r['media_id']): ?><br><a href="<?= View::e($base) ?>media/<?= (int) $r['media_id'] ?>/">Open the file in Media</a><?php endif; ?>
                <?php if ($r['automation_id'] && $r['automation_name'] !== null): ?><br><a href="<?= View::e($base) ?>forms/automations/<?= (int) $r['automation_id'] ?>/edit/">Open automation “<?= View::e((string) $r['automation_name']) ?>”</a><?php endif; ?></td>
            <td class="actions">
                <?php $target = $r['content_title'] ?? $r['automation_name']; if ($r['has_before'] && $target !== null): ?>
                    <?php if ($r['restored_at']): ?><span class="small muted">Restored <?= View::e(Format::date($r['restored_at'], true)) ?></span><?php endif; ?>
                    <form method="post" action="<?= View::e($base) ?>api/log/<?= (int) $r['id'] ?>/restore" data-confirm="Replace the current version of “<?= View::e((string) $target) ?>” with the version before this change?"><?= Csrf::field() ?><button class="btn btn-sm btn-secondary">Restore previous version</button></form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
