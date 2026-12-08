<?php use App\Core\{View, Csrf};
$label = $item['name'] ?: $item['email']; ?>
<div class="page-head">
    <h1>Delete <?= View::e($label) ?></h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>users/">← All users</a>
</div>
<form method="post" action="<?= View::e($base) ?>users/<?= (int) $item['id'] ?>/delete" class="card narrow">
    <?= Csrf::field() ?>
    <?php if ($items > 0): ?>
        <p><strong><?= $items ?></strong> content item(s) are by <?= View::e($label) ?>. Choose who takes them over:</p>
        <label class="field"><span>Move content to</span>
            <select name="successor_id" required>
                <option value="">Choose…</option>
                <?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"><?= View::e($o['name'] ?: $o['email']) ?></option><?php endforeach; ?>
            </select>
        </label>
    <?php else: ?>
        <p><?= View::e($label) ?> has no content.</p>
    <?php endif; ?>
    <?php if ($profile): ?>
        <p>The profile page <code><?= View::e($profile['path']) ?></code> will be deleted<?= $profile['status'] === 'published' ? ' and its URL will redirect (301) to <code>/avtorji</code>' : '' ?>.</p>
    <?php endif; ?>
    <p class="muted small">Images stay in the media library. This cannot be undone.</p>
    <div class="form-actions"><a class="btn btn-secondary" href="<?= View::e($base) ?>users/">Cancel</a><button class="btn btn-danger">Delete user</button></div>
</form>
