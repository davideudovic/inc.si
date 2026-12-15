<?php use App\Core\{View, Csrf, Format}; ?>
<div class="page-head">
    <h1><?= View::e($m['original_name']) ?></h1>
    <a class="btn btn-link" href="<?= View::e($base) ?>media/">← Media library</a>
</div>
<div class="grid-main">
    <div class="col-main">
        <div class="card media-preview">
            <?php if ($m['kind'] === 'image'): ?>
                <img src="<?= View::e($m['path']) ?>" alt="<?= View::e($m['alt']) ?>">
            <?php elseif ($m['kind'] === 'document'): ?>
                <p><span class="media-doc media-doc--inline" aria-hidden="true">PDF</span> <a href="<?= View::e($m['path']) ?>" target="_blank" rel="noopener">Open <?= View::e($m['original_name']) ?></a></p>
                <p class="help">Link to it from content as a download: <code>&lt;ul class="downloads"&gt;&lt;li&gt;&lt;a href="<?= View::e($m['path']) ?>"&gt;Name &lt;span class="file-meta"&gt;PDF · <?= View::e(\App\Core\Format::bytes((int) $m['size'])) ?>&lt;/span&gt;&lt;/a&gt;&lt;/li&gt;&lt;/ul&gt;</code></p>
            <?php else: ?>
                <video src="<?= View::e($m['path']) ?>" controls preload="metadata"></video>
            <?php endif; ?>
        </div>
        <div class="card">
            <h2>Where it's used</h2>
            <?php if (!$usage): ?>
                <p class="muted">Not used anywhere yet.</p>
            <?php else: ?>
                <ul class="usage-list">
                <?php foreach ($usage as $u): ?>
                    <li>
                        <?php if ($u['context'] === 'template'): ?>
                            <a href="<?= View::e($base) ?>templates/<?= (int) $u['id'] ?>/edit/"><?= View::e($u['title']) ?></a> <span class="badge badge-muted">Template</span>
                        <?php elseif ($u['context'] === 'user'): ?>
                            <a href="<?= View::e($base) ?>users/<?= (int) $u['id'] ?>/edit/"><?= View::e($u['title']) ?></a> <span class="badge badge-muted">User</span>
                        <?php elseif ($u['context'] === 'settings'): ?>
                            <a href="<?= View::e($base) ?>settings/?tab=seo"><?= View::e($u['title']) ?></a> <span class="badge badge-muted">Settings</span>
                        <?php else: ?>
                            <a href="<?= View::e($base) ?>content/<?= (int) $u['id'] ?>/edit/"><?= View::e($u['title']) ?></a>
                            <span class="badge badge-muted"><?= $u['context'] === 'featured' ? 'Featured image' : 'In content' ?></span>
                            <span class="mono small muted"><?= View::e($u['path']) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-side">
        <form class="card" method="post" action="<?= View::e($base) ?>media/<?= (int) $m['id'] ?>/update">
            <?= Csrf::field() ?>
            <?php if ($m['kind'] === 'image'): ?>
            <label class="field">
                <span>Alt text</span>
                <textarea name="alt" rows="3" maxlength="255" placeholder="Describe the image for screen readers and search engines"><?= View::e($m['alt']) ?></textarea>
                <p class="help">Updates automatically everywhere the image is used.</p>
            </label>
            <?php else: ?><input type="hidden" name="alt" value=""><?php endif; ?>
            <label class="field"><span>Title</span><input type="text" name="title" value="<?= View::e($m['title']) ?>"></label>
            <label class="field"><span>Category</span>
                <select name="category_id">
                    <option value="">- no category -</option>
                    <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $m['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= View::e($c['name']) ?></option><?php endforeach; ?>
                </select></label>
            <button class="btn btn-primary">Save details</button>
        </form>
        <div class="card small">
            <dl class="meta-list">
                <dt>URL</dt><dd><input type="text" readonly value="<?= View::e($m['path']) ?>" class="mono" data-select-on-click></dd>
                <dt>Type</dt><dd><?= View::e($m['mime']) ?></dd>
                <?php if ($m['width']): ?><dt>Dimensions</dt><dd><?= (int) $m['width'] ?> × <?= (int) $m['height'] ?> px</dd><?php endif; ?>
                <dt>Size</dt><dd><?= Format::bytes((int) $m['size']) ?></dd>
                <?php if (!empty($m['original_path'])): ?>
                <dt>Original</dt><dd><a href="<?= View::e($m['original_path']) ?>" target="_blank" rel="noopener">Open original</a>
                    <span class="muted">(<?= View::e(strtoupper(pathinfo($m['original_path'], PATHINFO_EXTENSION))) ?>, <?= Format::bytes((int) $m['original_size']) ?>)</span>
                    <p class="help">The file as uploaded, before it was made web-ready. Not used on the site; its name has a random part so visitors cannot guess it.</p></dd>
                <?php endif; ?>
                <dt>Uploaded</dt><dd><?= View::e(Format::date($m['created_at'], true)) ?></dd>
            </dl>
        </div>
        <form class="card" method="post" enctype="multipart/form-data" action="<?= View::e($base) ?>media/<?= (int) $m['id'] ?>/replace"
              data-confirm="Replace this file everywhere it is used? The old file is deleted.">
            <?= Csrf::field() ?>
            <label class="field"><span>Replace file</span>
                <input type="file" name="file" required accept="<?= $m['kind'] === 'image' ? 'image/jpeg,image/png,image/webp,image/gif,image/avif' : ($m['kind'] === 'document' ? 'application/pdf' : 'video/mp4,video/webm') ?>">
                <p class="help">Same item, new file: alt text, category and every place it is used stay (pages, featured image, author photo). The file gets a new URL, so visitors see the change at once.</p>
            </label>
            <button class="btn btn-secondary">Replace file</button>
        </form>
        <form method="post" action="<?= View::e($base) ?>media/<?= (int) $m['id'] ?>/delete"
              data-confirm="<?= $usage ? 'This file is used in ' . count($usage) . ' place(s) - those will show a broken image. Delete anyway?' : 'Delete this file?' ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="force" value="1">
            <button class="btn btn-danger btn-sm">Delete file</button>
        </form>
    </div>
</div>
