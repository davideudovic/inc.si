<?php use App\Core\{View, Format, Csrf, Icons}; ?>
<div class="page-head">
    <h1>Content</h1>
    <a class="btn btn-primary" href="<?= View::e($base) ?>content/new/<?= $filters['category'] ? '?category=' . (int) $filters['category'] : '' ?>"><?= Icons::svg('plus', 16) ?>Add new</a>
</div>

<form class="filters" method="get">
    <select name="category" data-autosubmit>
        <option value="all" <?= $filters['category'] ? '' : 'selected' ?>>All categories</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $filters['category'] == $c['id'] ? 'selected' : '' ?>><?= View::e($c['name']) ?> (<?= (int) $c['items'] ?>)</option>
        <?php endforeach; ?>
    </select>
    <select name="status" data-autosubmit>
        <option value="">Any status</option>
        <option value="published" <?= $filters['status'] === 'published' ? 'selected' : '' ?>>Published</option>
        <option value="draft" <?= $filters['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
    </select>
    <input type="search" name="q" value="<?= View::e($filters['q']) ?>" placeholder="Search title or URL">
    <button class="btn btn-secondary">Apply filter</button>
</form>

<?php if (!$items): ?>
    <div class="empty">No content yet. <a href="<?= View::e($base) ?>content/new/">Create the first page</a>.</div>
<?php else: ?>
<table class="table content-list">
    <thead><tr><th>Image</th><th>Title</th><th>Author</th><?php if (!$filters['category']): ?><th>Category</th><?php endif; ?><th>Status</th><th>SEO</th><th title="Reader feedback under articles: likes / dislikes">Feedback</th><th>Created</th><th>Updated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $i):
        $noindex = $i['robots'] === 'noindex' || ($i['robots'] === 'inherit' && $i['cat_noindex']);
        $seoMissing = array_keys(array_filter(['meta title' => $i['meta_title'] === '', 'meta description' => $i['meta_description'] === ''])); ?>
        <tr>
            <td class="content-thumb-cell"><?php if ($i['thumb']): ?><img class="content-thumb" src="<?= View::e($i['thumb']) ?>" alt="<?= View::e((string) $i['thumb_alt']) ?>" loading="lazy"><?php else: ?><span class="content-thumb content-thumb--empty" title="No featured image"><?= Icons::svg('photo', 16) ?></span><?php endif; ?></td>
            <td>
                <a class="strong" href="<?= View::e($base) ?>content/<?= (int) $i['id'] ?>/edit/"><?= View::e($i['title']) ?></a>
                <?php if ((int) $i['id'] === $homepageId): ?><span class="badge badge-brand">Homepage</span><?php endif; ?>
                <div class="muted small mono"><?= View::e($i['path']) ?></div>
                <?php if ($i['parent_id']): ?><div class="muted small">Subpage of <a href="<?= View::e($base) ?>content/<?= (int) $i['parent_id'] ?>/edit/"><?= View::e($i['parent_title']) ?></a></div><?php endif; ?>
            </td>
            <td class="content-author"><?php if ($i['author_id']): ?><div class="user-cell"><?php if ($i['author_avatar']): ?><img class="user-avatar user-avatar--sm" src="<?= View::e($i['author_avatar']) ?>" alt=""><?php else: ?><span class="user-avatar user-avatar--sm" aria-hidden="true"><?= View::e(\App\Cms\Authors::initials((string) $i['author'])) ?></span><?php endif; ?><a href="<?= View::e($base) ?>users/<?= (int) $i['author_id'] ?>/edit/"><?= View::e($i['author']) ?></a></div><?php else: ?><span class="muted">-</span><?php endif; ?></td>
            <?php if (!$filters['category']): ?><td><?= View::e($i['category']) ?></td><?php endif; ?>
            <td><span class="badge <?= $i['status'] === 'published' ? 'badge-success' : '' ?>"><?= ucfirst($i['status']) ?></span>
                <?php if ($i['awaiting_js']): ?><br><a class="badge badge-warn" href="<?= View::e($base) ?>content/<?= (int) $i['id'] ?>/edit/#review-js" title="JavaScript from the API waits for approval"><?= $i['pending_publish'] ? 'Approve to publish' : 'JS to approve' ?></a><?php endif; ?>
                <?php if ($i['awaiting_changes']): ?><br><a class="badge badge-warn" href="<?= View::e($base) ?>content/<?= (int) $i['id'] ?>/edit/#review-changes" title="Changes from the API wait for approval">Changes to approve</a><?php endif; ?></td>
            <td>
                <?php if ($noindex): ?><span class="badge badge-muted" title="Hidden from search engines">noindex</span>
                <?php elseif ($seoMissing): ?><span class="badge badge-warn" title="Missing: <?= View::e(implode(', ', $seoMissing)) ?>">Needs work</span>
                <?php else: ?><span class="badge badge-success">OK</span><?php endif; ?>
            </td>
            <td class="small nowrap"><?php $v = $votes[(int) $i['id']] ?? null; if ($v): ?><span title="Likes"><?= Icons::svg('thumb-up', 14) ?> <?= (int) $v['likes'] ?></span> <span class="muted" title="Dislikes"><?= Icons::svg('thumb-down', 14) ?> <?= (int) $v['dislikes'] ?></span><?php else: ?><span class="muted">-</span><?php endif; ?></td>
            <?php foreach (['created_at', 'updated_at'] as $col): ?>
            <td class="small content-date"><?= View::e(Format::date($i[$col])) ?><br><span class="muted"><?= View::e(substr(Format::date($i[$col], true), strlen(Format::date($i[$col])) + 1)) ?></span></td>
            <?php endforeach; ?>
            <td class="actions">
                <?php if ($i['status'] === 'published'): ?><a href="<?= View::e($i['path']) ?>" target="_blank" rel="noopener">View</a><?php endif; ?>
                <a href="<?= View::e($base) ?>content/<?= (int) $i['id'] ?>/edit/">Edit</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php include __DIR__ . '/../partials/pagination.php'; ?>
<?php endif; ?>
