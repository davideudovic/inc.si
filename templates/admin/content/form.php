<?php use App\Core\{View, Csrf, Format, Settings, Icons};
$publishedLocal = '';
if ($item['published_at']) {
    $publishedLocal = (new DateTimeImmutable($item['published_at'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone(Settings::get('timezone') ?: 'UTC'))->format('Y-m-d\TH:i');
}
?>
<div class="page-head">
    <h1><?= $item['id'] ? 'Edit content' : 'Add content' ?></h1>
    <?php if ($item['id'] && $item['status'] === 'published'): ?>
        <a class="btn btn-secondary" href="<?= View::e($item['path']) ?>" target="_blank" rel="noopener">View page<?= Icons::svg('external-link', 16) ?></a>
    <?php endif; ?>
</div>

<?php if ($review): ?>
<div class="card review-js" id="review-js">
    <h2>JavaScript waits for approval</h2>
    <p class="small">Sent by <strong><?= View::e($review['key']) ?></strong> through the API on <?= View::e(Format::date($review['at'], true)) ?>.
        <?= $review['publish'] ? 'The assistant asked to <strong>publish</strong> this item: approving publishes it.' : ($item['status'] === 'published' ? 'The page is live with its previous JavaScript until you approve.' : 'The item stays a draft.') ?>
        JavaScript runs in every visitor's browser: approve only code you understand.</p>
    <?php if ($review['flags']): ?>
        <div class="alert-warn"><strong>Check before approving:</strong><ul><?php foreach ($review['flags'] as $f): ?><li><?= View::e($f) ?></li><?php endforeach; ?></ul></div>
    <?php else: ?><p class="small muted">No risky patterns found (redirects, cookies, eval, requests, hidden code). Still read it.</p><?php endif; ?>
    <div class="review-code">
        <div><span class="small muted">Proposed JavaScript</span><pre class="mono"><?= View::e($review['js']) ?></pre></div>
        <div><span class="small muted">Current JavaScript</span><pre class="mono"><?= $review['current'] !== '' ? View::e($review['current']) : '<span class="muted">none</span>' ?></pre></div>
    </div>
    <?php if ($canEditJs): ?>
    <div class="form-actions">
        <form method="post" action="<?= View::e($base) ?>content/<?= (int) $item['id'] ?>/js-reject"><?= Csrf::field() ?><button class="btn btn-danger" data-confirm-click="Reject this JavaScript? The assistant's version is discarded.">Reject JavaScript</button></form>
        <form method="post" action="<?= View::e($base) ?>content/<?= (int) $item['id'] ?>/js-approve"><?= Csrf::field() ?><button class="btn btn-primary"><?= $review['publish'] && $item['status'] !== 'published' ? 'Approve JavaScript and publish' : 'Approve JavaScript' ?></button></form>
    </div>
    <?php else: ?><p class="small"><strong>An administrator must approve it.</strong></p><?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($proposal)): ?>
<div class="card review-js" id="review-changes">
    <h2>Changes wait for approval</h2>
    <p class="small">Proposed by <strong><?= View::e($proposal['key']) ?></strong> through the API<?= $proposal['at'] ? ' on ' . View::e(Format::date($proposal['at'], true)) : '' ?>.
        The page is live without them until you approve. Approving replaces these fields; the current version stays in the API log, so it can be restored.</p>
    <table class="table review-changes">
        <thead><tr><th>Field</th><th>Now</th><th>Proposed</th></tr></thead>
        <tbody>
        <?php foreach ($proposal['rows'] as $r): ?>
            <tr>
                <th scope="row"><?= View::e($r['label']) ?></th>
                <?php if ($r['diff'] !== null): ?>
                    <td colspan="2"><pre class="mono diff"><?php foreach ($r['diff'] as [$op, $line]): ?><span class="diff-<?= ['=' => 'same', '-' => 'del', '+' => 'add', '…' => 'gap'][$op] ?>"><?= $op === '…' ? View::e($line !== '' ? $line : '…') : View::e(($op === '=' ? '  ' : $op . ' ') . $line) ?></span><?php endforeach; ?></pre></td>
                <?php else: ?>
                    <td><?= $r['old'] !== '' ? View::e($r['old']) : '<span class="muted">empty</span>' ?></td>
                    <td><?= $r['new'] !== '' ? View::e($r['new']) : '<span class="muted">empty</span>' ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($canEditJs): ?>
    <div class="form-actions">
        <form method="post" action="<?= View::e($base) ?>content/<?= (int) $item['id'] ?>/changes-reject"><?= Csrf::field() ?><button class="btn btn-danger" data-confirm-click="Reject these changes? The assistant's proposal is discarded.">Reject changes</button></form>
        <form method="post" action="<?= View::e($base) ?>content/<?= (int) $item['id'] ?>/changes-approve"><?= Csrf::field() ?><button class="btn btn-primary">Approve and publish changes</button></form>
    </div>
    <?php else: ?><p class="small"><strong>An administrator must approve them.</strong></p><?php endif; ?>
</div>
<?php endif; ?>

<form method="post" action="<?= View::e($base) ?>content/save" class="content-form" id="content-form"
      data-site-url="<?= View::e($siteUrl) ?>" data-site-name="<?= View::e($siteName) ?>" data-title-template="<?= View::e($titleTemplate) ?>">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= View::e($item['id'] ?? '') ?>">

    <div class="grid-main">
        <div class="col-main">
            <div class="card">
                <label class="field">
                    <span>Title <small class="muted">(page H1)</small></span>
                    <input type="text" name="title" value="<?= View::e($item['title']) ?>" required maxlength="255" class="input-lg" data-seo="title">
                </label>
                <label class="field">
                    <span>URL</span>
                    <div class="slug-row">
                        <span class="mono muted" data-slug-prefix></span>
                        <input type="text" name="slug" value="<?= View::e($item['slug']) ?>" class="mono" placeholder="auto from title" data-seo="slug">
                    </div>
                    <?php if ($item['id'] && $item['status'] === 'published'): ?>
                        <p class="help">Changing the URL of a published page automatically creates a 301 redirect from the old one.</p>
                    <?php endif; ?>
                </label>
                <div class="field">
                    <span class="label">Page code <small class="muted">(HTML by the <a href="<?= View::e($base) ?>design/">design system</a> rules; Ctrl+S saves)</small></span>
                    <?php $editorName = 'body'; $editorValue = $item['body'] ?? ''; $editorCss = (string) ($item['css'] ?? ''); $editorJs = (string) ($item['js'] ?? '');
                    $editorJsReadonly = !$canEditJs; $editorPreview = $base . 'content/preview';
                    include __DIR__ . '/../partials/editor.php'; ?>
                </div>
                <label class="field">
                    <span>Excerpt <small class="muted">(used in listings and as fallback description)</small></span>
                    <textarea name="excerpt" rows="3"><?= View::e($item['excerpt']) ?></textarea>
                </label>
            </div>

            <div class="card">
                <h2>Search engine optimization</h2>
                <div class="serp" aria-label="Google preview">
                    <div class="serp-url" data-serp-url></div>
                    <div class="serp-title" data-serp-title></div>
                    <div class="serp-desc" data-serp-desc></div>
                </div>
                <label class="field">
                    <span>Focus keyword</span>
                    <input type="text" name="focus_keyword" value="<?= View::e($item['focus_keyword']) ?>" data-seo="keyword" placeholder="e.g. investicijsko svetovanje">
                </label>
                <label class="field">
                    <span>Meta title <small class="counter" data-counter="60"></small></span>
                    <input type="text" name="meta_title" value="<?= View::e($item['meta_title']) ?>" maxlength="255" data-seo="meta_title" placeholder="Defaults to the title">
                </label>
                <label class="field">
                    <span>Meta description <small class="counter" data-counter="160"></small></span>
                    <textarea name="meta_description" rows="3" maxlength="400" data-seo="meta_description"><?= View::e($item['meta_description']) ?></textarea>
                </label>
                <ul class="seo-checks" data-seo-checks></ul>
                <details>
                    <summary>Advanced</summary>
                    <div class="grid-2">
                        <label class="field">
                            <span>Search engine indexing</span>
                            <select name="robots">
                                <option value="inherit" <?= $item['robots'] === 'inherit' ? 'selected' : '' ?>>Inherit from category</option>
                                <option value="index" <?= $item['robots'] === 'index' ? 'selected' : '' ?>>Index (show in search)</option>
                                <option value="noindex" <?= $item['robots'] === 'noindex' ? 'selected' : '' ?>>Noindex (hide from search)</option>
                            </select>
                        </label>
                        <label class="field">
                            <span>Canonical URL</span>
                            <input type="text" name="canonical_url" value="<?= View::e($item['canonical_url']) ?>" placeholder="Leave empty = this page">
                        </label>
                    </div>
                </details>
            </div>
        </div>

        <div class="col-side">
            <div class="card">
                <label class="field">
                    <span>Status</span>
                    <select name="status">
                        <option value="draft" <?= $item['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="published" <?= $item['status'] === 'published' ? 'selected' : '' ?>>Published</option>
                    </select>
                </label>
                <label class="field">
                    <span>Publish date</span>
                    <input type="datetime-local" name="published_at" value="<?= View::e($publishedLocal) ?>">
                    <p class="help">Empty = now, when published.</p>
                </label>
                <label class="field">
                    <span>Category</span>
                    <select name="category_id" data-category-select>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" data-prefix="<?= View::e($c['url_prefix']) ?>" data-noindex="<?= (int) $c['noindex'] ?>"
                                <?= (int) $item['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= View::e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field">
                    <span>Parent page</span>
                    <select name="parent_id" data-parent-select>
                        <option value="">- None (top level) -</option>
                        <?php foreach ($parents as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" data-path="<?= View::e($p['path']) ?>" <?= (int) ($item['parent_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= View::e($p['title']) ?> (<?= View::e($p['path']) ?>)<?= $p['status'] === 'draft' ? ' - draft' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="help">The URL becomes the parent's URL + this slug (e.g. /posvet/hvala). Category still decides listing, noindex and sitemap. Changing a URL moves all subpages along, with 301 redirects.</p>
                </label>
                <?php if (!empty($children)): ?>
                    <div class="field"><span class="label">Subpages</span>
                        <ul class="plain-list small">
                            <?php foreach ($children as $ch): ?><li><a href="<?= View::e($base) ?>content/<?= (int) $ch['id'] ?>/edit/"><?= View::e($ch['title']) ?></a> <span class="muted mono"><?= View::e($ch['path']) ?></span></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($item['id']): ?><p class="help"><a href="<?= View::e($base) ?>content/new/?category=<?= (int) $item['category_id'] ?>&amp;parent=<?= (int) $item['id'] ?>">+ Add a subpage</a></p><?php endif; ?>
                <label class="field">
                    <span>Author</span>
                    <select name="author_id">
                        <option value="">No named author (company)</option>
                        <?php foreach ($authors as $au): ?>
                            <option value="<?= (int) $au['id'] ?>" <?= (int) ($item['author_id'] ?? 0) === (int) $au['id'] ? 'selected' : '' ?>><?= View::e($au['name'] ?: $au['email']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="help">Shown with the date and in the author box. Authors are managed under <a href="<?= View::e($base) ?>users/">Users</a>.</p>
                </label>
                <?php if ($profileOf): ?>
                    <p class="help">This is the profile page of <a href="<?= View::e($base) ?>users/<?= (int) $profileOf['id'] ?>/edit/"><?= View::e($profileOf['name']) ?></a>. Photo and title are edited there; the short description can be edited there or as the excerpt here (they stay in sync). The body holds the longer text. Their articles are listed below it automatically.</p>
                <?php endif; ?>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Save content</button>
                </div>
                <?php if ($item['id']): ?>
                    <p class="muted small">Last updated <?= View::e(Format::date($item['updated_at'], true)) ?></p>
                <?php endif; ?>
            </div>

            <div class="card">
                <span class="label">Featured image</span>
                <?php $fieldName = 'featured_media_id'; $media = $featured; $fieldHelp = 'Used for social sharing (Open Graph) and listings.';
                include __DIR__ . '/../partials/media-field.php'; ?>
            </div>
            <?php if ($votes !== null && ($votes['likes'] || $votes['dislikes'] || !empty(array_filter($categories, fn($c) => (int) $c['id'] === (int) $item['category_id'] && !empty($c['show_date']))))): ?>
            <div class="card">
                <span class="label">Reader feedback</span>
                <p class="vote-counts"><span title="Likes"><?= \App\Core\Icons::svg('thumb-up', 18) ?> <strong><?= (int) $votes['likes'] ?></strong></span>
                    <span title="Dislikes"><?= \App\Core\Icons::svg('thumb-down', 18) ?> <strong><?= (int) $votes['dislikes'] ?></strong></span>
                    <span class="muted small"><?= ($votes['likes'] + $votes['dislikes']) ? \App\Cms\Votes::share((int) $votes['likes'], (int) $votes['dislikes']) . ' liked' : 'No votes yet' ?></span></p>
                <p class="help">Buttons under the article ("Vam je bil članek všeč? Sporočite avtorju:"). One vote per reader and day; readers don't see the counts.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($item['id']): ?>
<form method="post" action="<?= View::e($base) ?>content/<?= (int) $item['id'] ?>/delete" class="danger-zone"
      data-confirm="Delete “<?= View::e($item['title']) ?>”? This cannot be undone.">
    <?= Csrf::field() ?>
    <button class="btn btn-danger btn-sm">Delete content</button>
</form>
<?php endif; ?>
