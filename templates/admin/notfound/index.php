<?php use App\Core\{View, Csrf, Format}; ?>
<div class="page-head"><h1>404 &amp; Redirects</h1></div>

<nav class="tabs">
    <a href="?tab=log" class="<?= $tab === 'log' ? 'is-active' : '' ?>">Not found (<?= (int) $counts['open404'] ?>)</a>
    <a href="?tab=redirects" class="<?= $tab === 'redirects' ? 'is-active' : '' ?>">Redirects (<?= (int) $counts['redirects'] ?>)</a>
</nav>

<?php if ($tab === 'log'): ?>
    <p class="muted">URLs visitors and bots requested that don't exist. Fix the most-hit ones with a redirect - it keeps the link value (SEO) and the visitor.</p>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="log">
        <input type="search" name="q" value="<?= View::e($q) ?>" placeholder="Search path">
        <label class="check inline"><input type="checkbox" name="ignored" value="1" <?= $showIgnored ? 'checked' : '' ?> data-autosubmit> Show ignored</label>
        <button class="btn btn-secondary">Apply filter</button>
    </form>

    <?php if (!$log): ?>
        <div class="empty">No 404s recorded<?= $showIgnored ? ' in ignored' : '' ?>. 🎉</div>
    <?php else: ?>
    <form method="post" action="<?= View::e($base) ?>404/blacklist" id="nf-blacklist" hidden>
        <?= Csrf::field() ?>
        <input type="hidden" name="path" value="">
        <input type="hidden" name="ignored" value="<?= $showIgnored ? '1' : '0' ?>">
    </form>
    <p class="help">Click a path to see its latest hits: time, IP address and browser. An address that only scans for weak spots can be added to the blacklist (403 on the whole site; undo in Settings → IPs). Hits with IP addresses are kept <?= \App\Core\NotFoundLogger::HIT_DAYS ?> days.</p>
    <form method="post" action="<?= View::e($base) ?>404/log">
        <?= Csrf::field() ?>
        <input type="hidden" name="ignored" value="<?= $showIgnored ? '1' : '0' ?>">
        <div class="bulk-bar">
            <select name="action">
                <?php if ($showIgnored): ?><option value="unignore">Un-ignore</option><?php else: ?><option value="ignore">Ignore</option><?php endif; ?>
                <option value="delete">Delete</option>
            </select>
            <button class="btn btn-sm btn-secondary">Apply to selected</button>
            <?php if (!$showIgnored): ?>
                <button class="btn btn-sm btn-link" name="action" value="clear" data-confirm-click="Clear the whole 404 log?">Clear log</button>
            <?php endif; ?>
        </div>
        <table class="table">
            <thead><tr><th class="w-check"><input type="checkbox" data-check-all></th><th>Path</th><th>Hits</th><th>Last seen</th><th>Last referrer</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($log as $r): ?>
                <tr>
                    <td><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
                    <td class="mono small break"><button type="button" class="nf-toggle" aria-expanded="false" aria-controls="nf-hits-<?= (int) $r['id'] ?>" data-hits="<?= View::e($base) ?>404/<?= (int) $r['id'] ?>/hits"><?= View::e($r['path']) ?></button></td>
                    <td><strong><?= Format::number((int) $r['hits']) ?></strong></td>
                    <td class="small"><?= View::e(Format::date($r['last_seen_at'], true)) ?></td>
                    <td class="small break muted" title="<?= View::e($r['last_agent']) ?>"><?= View::e($r['last_referrer'] ?: '-') ?></td>
                    <td class="actions"><a href="?tab=redirects&amp;source=<?= View::e(urlencode($r['path'])) ?>#redirect-form">Redirect →</a></td>
                </tr>
                <tr class="nf-hits" id="nf-hits-<?= (int) $r['id'] ?>" hidden><td></td><td colspan="5"><div class="nf-hits-body"></div></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </form>
    <?php endif; ?>

<?php else: ?>
    <form method="post" action="<?= View::e($base) ?>404/redirects/save" class="card redirect-form" id="redirect-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= View::e($edit['id'] ?? '') ?>">
        <h2><?= $edit ? 'Edit redirect' : 'Add redirect' ?></h2>
        <div class="redirect-row">
            <label class="field"><span>From (old path)</span>
                <input type="text" name="source_path" class="mono" required placeholder="/old-page" value="<?= View::e($edit['source_path'] ?? $prefillSource) ?>" <?= $prefillSource ? '' : 'autofocus' ?>></label>
            <label class="field"><span>To (new path or URL)</span>
                <input type="text" name="target_url" class="mono" placeholder="/new-page" value="<?= View::e($edit['target_url'] ?? '') ?>" <?= $prefillSource ? 'autofocus' : '' ?>></label>
            <label class="field"><span>Type</span>
                <select name="status_code">
                    <?php foreach ([301 => '301 Permanent', 302 => '302 Temporary', 307 => '307 Temporary (keep method)', 308 => '308 Permanent (keep method)', 410 => '410 Gone (deleted)'] as $c => $l): ?>
                        <option value="<?= $c ?>" <?= (int) ($edit['status_code'] ?? 301) === $c ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select></label>
            <div class="field"><span class="label">&nbsp;</span><?php if ($edit): ?><a href="?tab=redirects" class="btn btn-secondary">Cancel editing</a> <?php endif; ?><button class="btn btn-primary">Save redirect</button></div>
        </div>
        <p class="help">Use 301 for pages that moved for good (passes SEO value). Use 410 for content removed on purpose.</p>
    </form>

    <form class="filters" method="get">
        <input type="hidden" name="tab" value="redirects">
        <input type="search" name="q" value="<?= View::e($q) ?>" placeholder="Search source or target">
        <button class="btn btn-secondary">Apply filter</button>
    </form>

    <?php if (!$redirects): ?>
        <div class="empty">No redirects yet.</div>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>From</th><th>To</th><th>Type</th><th>Hits</th><th>Last hit</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($redirects as $r): ?>
            <tr>
                <td class="mono small break"><?= View::e($r['source_path']) ?></td>
                <td class="mono small break"><?= (int) $r['status_code'] === 410 ? '<span class="muted">-</span>' : View::e($r['target_url']) ?></td>
                <td><span class="badge"><?= (int) $r['status_code'] ?></span><?php if ($r['is_auto']): ?> <span class="badge badge-muted" title="Created automatically when a URL changed">auto</span><?php endif; ?></td>
                <td><?= Format::number((int) $r['hits']) ?></td>
                <td class="small"><?= View::e(Format::date($r['last_hit_at'], true)) ?: '-' ?></td>
                <td class="actions">
                    <a href="?tab=redirects&amp;edit=<?= (int) $r['id'] ?>#redirect-form">Edit</a>
                    <form method="post" action="<?= View::e($base) ?>404/redirects/<?= (int) $r['id'] ?>/delete" class="inline" data-confirm="Delete this redirect?">
                        <?= Csrf::field() ?><button class="btn-link danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
<?php endif; ?>
