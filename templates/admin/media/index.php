<?php use App\Core\{View, Csrf, Format}; ?>
<div class="page-head"><h1>Media</h1><a class="btn btn-secondary" href="<?= View::e($base) ?>media/categories/">Manage categories</a></div>

<div class="stats-row">
    <div class="stat"><strong><?= Format::number((int) $stats['images']) ?></strong><span>Images</span></div>
    <div class="stat"><strong><?= Format::number((int) $stats['videos']) ?></strong><span>Videos</span></div>
    <a class="stat <?= $stats['missing_alt'] ? 'stat-warn' : '' ?>" href="?show=missing-alt"><strong><?= Format::number((int) $stats['missing_alt']) ?></strong><span>Missing alt text</span></a>
    <div class="stat"><strong><?= Format::bytes((int) $stats['bytes']) ?></strong><span>Total size</span></div>
</div>

<form class="dropzone" method="post" action="<?= View::e($base) ?>media/upload" enctype="multipart/form-data" data-dropzone>
    <?= Csrf::field() ?>
    <p class="small" style="margin-bottom:8px">Upload into
        <select name="category_id" class="inline-select" aria-label="Category for new uploads">
            <option value="">- no category -</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (string) $filters['category'] === (string) $c['id'] ? 'selected' : '' ?>><?= View::e($c['name']) ?></option><?php endforeach; ?>
        </select></p>
    <p><strong>Drop images, videos or PDFs here</strong> or <label class="link">browse<input type="file" name="files[]" multiple accept="<?= View::e($allowed) ?>" hidden></label></p>
    <p class="muted small">JPG, PNG, WebP, GIF, AVIF, MP4, WebM · max 50 MB · file names become SEO-friendly automatically</p>
</form>

<?php $qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge($filters, ['page' => null], $over), fn($v) => $v !== '' && $v !== null)); ?>
<nav class="chips" aria-label="Categories">
    <a href="<?= View::e($qs(['category' => null])) ?>" class="<?= $filters['category'] === '' ? 'is-active' : '' ?>">All <span><?= (int) $stats['total'] ?></span></a>
    <?php foreach ($categories as $c): ?>
        <a href="<?= View::e($qs(['category' => $c['id']])) ?>" class="<?= (string) $filters['category'] === (string) $c['id'] ? 'is-active' : '' ?>"><?= View::e($c['name']) ?> <span><?= (int) $c['items'] ?></span></a>
    <?php endforeach; ?>
    <?php if ($uncategorized): ?><a href="<?= View::e($qs(['category' => 'none'])) ?>" class="<?= $filters['category'] === 'none' ? 'is-active' : '' ?>">Uncategorized <span><?= $uncategorized ?></span></a><?php endif; ?>
</nav>

<form class="filters" method="get">
    <input type="hidden" name="category" value="<?= View::e($filters['category']) ?>">
    <select name="kind" data-autosubmit>
        <option value="">All types</option>
        <option value="image" <?= $filters['kind'] === 'image' ? 'selected' : '' ?>>Images</option>
        <option value="video" <?= $filters['kind'] === 'video' ? 'selected' : '' ?>>Videos</option>
        <option value="document" <?= $filters['kind'] === 'document' ? 'selected' : '' ?>>Documents (PDF)</option>
    </select>
    <select name="show" data-autosubmit>
        <option value="">All files</option>
        <option value="missing-alt" <?= $filters['show'] === 'missing-alt' ? 'selected' : '' ?>>Missing alt text</option>
        <option value="unused" <?= $filters['show'] === 'unused' ? 'selected' : '' ?>>Not used anywhere</option>
    </select>
    <input type="search" name="q" value="<?= View::e($filters['q']) ?>" placeholder="Search name or alt">
    <button class="btn btn-secondary">Apply filter</button>
</form>

<?php if (!$items): ?>
    <div class="empty">No files found.</div>
<?php else: ?>
<form method="post" action="<?= View::e($base) ?>media/bulk" id="media-bulk">
    <?= Csrf::field() ?>
    <input type="hidden" name="back" value="<?= View::e('?' . http_build_query(array_filter($filters))) ?>">
    <div class="bulk-bar">
        <label class="check inline"><input type="checkbox" data-check-all> Select all</label>
        <span class="muted small" data-selected-count>0 selected</span>
        <select name="category_id" aria-label="Move to category">
            <option value="">- no category -</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= View::e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-secondary">Move selected</button>
    </div>
</form>
<?php $catNames = array_column($categories, 'name', 'id'); ?>
<div class="media-grid">
    <?php foreach ($items as $m): ?>
    <div class="media-card">
        <label class="media-select" title="Select"><input type="checkbox" name="ids[]" value="<?= (int) $m['id'] ?>" form="media-bulk" aria-label="Select <?= View::e($m['original_name']) ?>"></label>
        <a class="media-thumb" href="<?= View::e($base) ?>media/<?= (int) $m['id'] ?>/">
            <?php if ($m['kind'] === 'image'): ?>
                <img src="<?= View::e($m['path']) ?>" alt="" loading="lazy">
            <?php elseif ($m['kind'] === 'document'): ?>
                <span class="media-doc" aria-hidden="true">PDF</span>
            <?php else: ?>
                <video src="<?= View::e($m['path']) ?>#t=0.5" preload="metadata" muted></video><span class="media-kind">▶ Video</span>
            <?php endif; ?>
        </a>
        <div class="media-meta">
            <div class="media-name" title="<?= View::e($m['original_name']) ?>"><?= View::e($m['original_name']) ?></div>
            <div class="muted small">
                <?= $m['width'] ? (int) $m['width'] . '×' . (int) $m['height'] . ' · ' : '' ?><?= Format::bytes((int) $m['size']) ?> ·
                <?= $m['uses'] ? 'used ' . (int) $m['uses'] . '×' : '<span class="text-warn">unused</span>' ?>
            </div>
            <?php if ($m['category_id']): ?><span class="badge badge-muted media-cat"><?= View::e($catNames[$m['category_id']] ?? '') ?></span><?php endif; ?>
            <?php if ($m['kind'] === 'image'): ?>
            <form class="alt-inline" method="post" action="<?= View::e($base) ?>media/<?= (int) $m['id'] ?>/update" data-alt-inline>
                <?= Csrf::field() ?>
                <input type="text" name="alt" value="<?= View::e($m['alt']) ?>" placeholder="Add alt text…" class="<?= $m['alt'] === '' ? 'is-missing' : '' ?>" aria-label="Alt text">
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php include __DIR__ . '/../partials/pagination.php'; ?>
<?php endif; ?>
