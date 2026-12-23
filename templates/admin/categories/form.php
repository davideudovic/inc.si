<?php use App\Core\{View, Csrf}; ?>
<div class="page-head">
    <h1><?= $item['id'] ? 'Edit category' : 'New category' ?></h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>categories/">← All categories</a>
</div>
<form method="post" action="<?= View::e($base) ?>categories/save" class="card narrow">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= View::e($item['id'] ?? '') ?>">
    <div class="grid-2">
        <label class="field"><span>Name</span><input type="text" name="name" value="<?= View::e($item['name']) ?>" required></label>
        <label class="field"><span>Slug</span><input type="text" name="slug" value="<?= View::e($item['slug']) ?>" class="mono" placeholder="auto from name"></label>
    </div>
    <label class="field">
        <span>URL prefix</span>
        <input type="text" name="url_prefix" value="<?= View::e($item['url_prefix']) ?>" class="mono" placeholder="empty = /{slug}">
        <p class="help">e.g. <code>novice</code> → <code>/novice/my-post</code>. Changing it on an existing category updates all its URLs and adds 301 redirects.</p>
    </label>
    <label class="field"><span>Description</span><textarea name="description" rows="2"><?= View::e($item['description']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="noindex" value="1" <?= $item['noindex'] ? 'checked' : '' ?>> Hide from search engines (noindex) - content can override</label>
    <label class="check"><input type="checkbox" name="in_sitemap" value="1" <?= $item['in_sitemap'] ? 'checked' : '' ?>> Include in XML sitemap</label>
    <label class="check"><input type="checkbox" name="show_date" value="1" <?= $item['show_date'] ? 'checked' : '' ?>> Show publish date (posts / articles)</label>
    <label class="check"><input type="checkbox" name="is_testing" value="1" <?= $item['is_testing'] ? 'checked' : '' ?>> Testing section: opens only with the testing password</label>
    <p class="help">Set the password in <a href="<?= View::e($base) ?>settings/">Settings &gt; General</a>. A testing section is always noindex and never in the sitemap, search, /objave or other lists. Through the API, content here is published at once.</p>
    <label class="field narrow-field"><span>Posts per page</span><input type="number" name="per_page" min="1" max="100" value="<?= $item['per_page'] ? (int) $item['per_page'] : '' ?>" placeholder="<?= (int) \App\Core\Settings::get('posts_per_page') ?>">
        <p class="help">Empty = the global setting.</p></label>
    <label class="field narrow-field"><span>Sort order</span><input type="number" name="sort_order" value="<?= (int) $item['sort_order'] ?>"></label>
    <div class="form-actions"><a class="btn btn-secondary" href="<?= View::e($base) ?>categories/">Back to categories</a><button class="btn btn-primary">Save category</button></div>
</form>
<?php if ($item['id']): ?>
<form method="post" action="<?= View::e($base) ?>categories/<?= (int) $item['id'] ?>/delete" class="danger-zone" data-confirm="Delete this category?">
    <?= Csrf::field() ?><button class="btn btn-danger btn-sm">Delete category</button>
</form>
<?php endif; ?>
