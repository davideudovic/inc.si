<?php use App\Core\{View, Csrf}; ?>
<div class="page-head">
    <h1>Permanent access for “<?= View::e($k['name']) ?>”</h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>api/">← Assistants &amp; keys</a>
</div>
<form class="card narrow" method="post" action="<?= View::e($base) ?>api/keys/<?= (int) $k['id'] ?>/permanent">
    <?= Csrf::field() ?>
    <p>With permanent access the key keeps working <strong>until you revoke it</strong>, also when nobody is watching. Anyone who has the token can then <?= $k['can_publish'] ? '<strong>publish</strong> and change published pages' : 'create and edit drafts' ?> and upload media.</p>
    <ul class="help">
        <li>Use it only for an assistant you trust and whose token is stored safely (not in chats, documents or code repositories).</li>
        <li>Check the <a href="<?= View::e($base) ?>api/log/?key=<?= (int) $k['id'] ?>">log</a> from time to time. You can switch back to 1 hour or revoke the key at any time.</li>
    </ul>
    <label class="check"><input type="checkbox" name="understand" value="1" required> I understand that this key works until I revoke it.</label>
    <label class="field"><span>Type the key name to confirm: <strong><?= View::e($k['name']) ?></strong></span><input type="text" name="confirm_name" required autocomplete="off"></label>
    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= View::e($base) ?>api/">Keep 1-hour access</a>
        <button class="btn btn-primary">Make access permanent</button>
    </div>
</form>
