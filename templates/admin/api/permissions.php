<?php use App\Core\{View, Csrf};
use App\Cms\ApiKeys; ?>
<div class="page-head">
    <h1>Permissions of “<?= View::e($k['name']) ?>”</h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>api/">← Assistants &amp; keys</a>
</div>
<form class="card narrow" method="post" action="<?= View::e($base) ?>api/keys/<?= (int) $k['id'] ?>/permissions">
    <?= Csrf::field() ?>
    <p class="muted">Changes apply to the key's next request. The assistant sees its permissions in <code>GET /api/v1</code> and in the instructions.</p>
    <?php $p = $k; include __DIR__ . '/_perms.php'; ?>
    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= View::e($base) ?>api/">Cancel</a>
        <button class="btn btn-primary">Save permissions</button>
    </div>
</form>
