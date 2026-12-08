<?php use App\Core\{View, Csrf}; ?>
<div class="page-head">
    <h1>Media categories</h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>media/">← Media library</a>
</div>
<p class="muted">Group files for easier finding (stock, photos, icons…). Categories are internal and never shown on the website. Deleting a category keeps its files.</p>
<div class="card narrow">
    <table class="table">
        <thead><tr><th>Name</th><th>Order</th><th>Files</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($categories as $c): ?>
            <tr>
                <td>
                    <form method="post" action="<?= View::e($base) ?>media/categories/save" class="inline-edit" id="cat-<?= (int) $c['id'] ?>">
                        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <input type="text" name="name" value="<?= View::e($c['name']) ?>" aria-label="Name" required>
                    </form>
                </td>
                <td><input type="number" name="sort_order" value="<?= (int) $c['sort_order'] ?>" form="cat-<?= (int) $c['id'] ?>" class="narrow-num" aria-label="Order"></td>
                <td><a href="<?= View::e($base) ?>media/?category=<?= (int) $c['id'] ?>"><?= (int) $c['items'] ?></a></td>
                <td class="actions">
                    <button class="btn btn-sm btn-secondary" form="cat-<?= (int) $c['id'] ?>">Save</button>
                    <form method="post" action="<?= View::e($base) ?>media/categories/<?= (int) $c['id'] ?>/delete" class="inline"
                          data-confirm="Delete category “<?= View::e($c['name']) ?>”? Its <?= (int) $c['items'] ?> file(s) will be kept as uncategorized.">
                        <?= Csrf::field() ?><button class="btn-link danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <form method="post" action="<?= View::e($base) ?>media/categories/save" class="form-actions" style="justify-content:flex-start">
        <?= Csrf::field() ?>
        <input type="text" name="name" placeholder="New category, e.g. Infografike" required class="inline-input" aria-label="New category name">
        <button class="btn btn-primary">Add category</button>
    </form>
</div>
