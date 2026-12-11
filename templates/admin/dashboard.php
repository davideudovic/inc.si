<?php use App\Core\{View, Format, Icons, Csrf}; use App\Cms\MarketData; ?>
<div class="page-head">
    <h1>Dashboard</h1>
    <a class="btn btn-primary" href="<?= View::e($base) ?>content/new/"><?= Icons::svg('plus', 16) ?>Add content</a>
</div>

<div class="card active-users" data-active-users="<?= View::e($base) ?>stats/active.json">
    <div class="active-now"><span class="live-dot" aria-hidden="true"></span><strong data-active-count><?= (int) $active['count'] ?></strong>
        <span>Current active users<br><small class="muted">people on the site in the last 5 minutes · updates every 30 s</small></span></div>
    <ul class="plain-list active-pages" data-active-pages>
        <?php foreach ($active['pages'] as $ap): ?><li><a href="<?= View::e($ap['path']) ?>" target="_blank" rel="noopener"><?= View::e($ap['title'] ?: $ap['path']) ?></a><span class="num"><?= (int) $ap['n'] ?></span></li><?php endforeach; ?>
        <?php if (!$active['pages']): ?><li class="muted">Nobody on the site right now.</li><?php endif; ?>
    </ul>
</div>
<div class="card stats-card">
    <div class="card-head"><h2>Traffic, last 30 days</h2><a class="btn btn-sm btn-secondary" href="<?= View::e($base) ?>stats/">All statistics</a></div>
    <?php $chartDays = $traffic; include __DIR__ . '/stats/_chart.php'; ?>
</div>
<div class="grid-2 align-start">
    <div class="card">
        <h2>Last 7 days</h2>
        <?php $tableDays = array_slice($traffic, -7); include __DIR__ . '/stats/_days.php'; ?>
    </div>
    <div class="card">
        <h2>Most viewed, last 7 days</h2>
        <?php if (!$topWeek): ?><p class="muted">No views yet.</p><?php else: ?>
        <ol class="plain-list top-pages">
            <?php foreach ($topWeek as $tp): ?>
                <li><a href="<?= View::e($tp['path']) ?>" target="_blank" rel="noopener"><?= View::e($tp['title'] ?: $tp['path']) ?></a>
                    <span class="muted small"><?= Format::number((int) $tp['views']) ?> views · <?= \App\Cms\Stats::duration($tp['avg_s'] !== null ? (int) $tp['avg_s'] : null) ?></span></li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
        <p class="small"><a href="<?= View::e($base) ?>stats/?period=30d#pages">Most viewed for other periods →</a></p>
    </div>
</div>

<?php if ($noindexSite): ?>
    <div class="alert alert-error"><?= Icons::svg('alert-triangle', 20) ?><span>The whole site is hidden from search engines. <a href="<?= View::e($base) ?>settings/?tab=seo">Change in Settings → SEO</a></span></div>
<?php endif; ?>

<?php if ($approvals): ?>
    <div class="card approvals" id="approvals">
        <h2><?= Icons::svg('alert-triangle', 20) ?>Waiting for approval <span class="badge badge-warn"><?= count($approvals) ?></span></h2>
        <ul class="plain-list">
            <?php foreach ($approvals as $ap): ?>
                <li><a href="<?= View::e($base) ?>content/<?= (int) $ap['id'] ?>/edit/<?= $ap['changes'] ? '#review-changes' : ($ap['js'] ? '#review-js' : '') ?>"><?= View::e($ap['title']) ?></a>
                    <span class="muted small"><?= View::e(implode(' · ', array_filter([
                        $ap['changes'] ? 'changes to published content' : null,
                        $ap['js'] ? 'page JavaScript' : null,
                        $ap['draft'] ? 'new draft to publish' : null,
                        $ap['key_name'] ? 'from ' . $ap['key_name'] : null,
                        Format::date($ap['since'], true),
                    ]))) ?></span></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="stats-row">
    <a class="stat" href="<?= View::e($base) ?>content/?status=published"><strong><?= Format::number((int) $stats['published']) ?></strong><span>Published</span></a>
    <a class="stat" href="<?= View::e($base) ?>content/?status=draft"><strong><?= Format::number((int) $stats['drafts']) ?></strong><span>Drafts</span></a>
    <a class="stat <?= $stats['seo_missing'] ? 'stat-warn' : '' ?>" href="<?= View::e($base) ?>content/?status=published"><strong><?= Format::number((int) $stats['seo_missing']) ?></strong><span>Missing meta tags</span></a>
    <a class="stat <?= $stats['missing_alt'] ? 'stat-warn' : '' ?>" href="<?= View::e($base) ?>media/?show=missing-alt"><strong><?= Format::number((int) $stats['missing_alt']) ?></strong><span>Images without alt</span></a>
    <a class="stat <?= $stats['open404'] ? 'stat-warn' : '' ?>" href="<?= View::e($base) ?>404/"><strong><?= Format::number((int) $stats['open404']) ?></strong><span>Unresolved 404s</span></a>
</div>

<div class="grid-2 align-start">
    <div class="card">
        <h2>Recently edited</h2>
        <?php if (!$recent): ?><p class="muted">Nothing yet.</p><?php else: ?>
        <ul class="plain-list">
            <?php foreach ($recent as $r): ?>
                <li><a href="<?= View::e($base) ?>content/<?= (int) $r['id'] ?>/edit/"><?= View::e($r['title']) ?></a>
                    <span class="muted small"><?= View::e($r['category']) ?> · <?= $r['status'] === 'draft' ? 'draft · ' : '' ?><?= View::e(Format::date($r['updated_at'], true)) ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Top 404s</h2>
        <?php if (!$top404): ?><p class="muted">No broken URLs recorded.</p><?php else: ?>
        <ul class="plain-list">
            <?php foreach ($top404 as $r): ?>
                <li><a class="mono small" href="<?= View::e($base) ?>404/?tab=redirects&amp;source=<?= View::e(urlencode($r['path'])) ?>#redirect-form"><?= View::e($r['path']) ?></a>
                    <span class="muted small"><?= Format::number((int) $r['hits']) ?> hits</span></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<div class="card">
    <h2>Live market data</h2>
    <p class="muted small">Primary source <a href="https://graf.incrementum.si/" target="_blank" rel="noopener">graf.incrementum.si</a>; a fallback (Binance, Alternative.me, CoinGecko, CBOE, ECB, FRED) fills in when it is down or stale. Refreshed every 3 hours by <code>bin/cron.php</code><?= $marketRun ? ', last run ' . View::e(Format::date($marketRun, true)) : '' ?>. In content: <code>{{market:value FG}}</code>, <code>{{market:table BTC,GOLD 1y indeks}}</code> (see Design system → Live market data).</p>
    <?php if (!$market): ?>
        <p class="alert-warn">No data yet. Use "Refresh market data".</p>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>Series</th><th>Latest value</th><th>Data to</th><th>Source</th></tr></thead>
        <tbody>
        <?php foreach ($market['series'] as $k => $sr): $stale = $sr['last_date'] < gmdate('Y-m-d', strtotime('-5 days')); ?>
            <tr>
                <td><strong><?= View::e($sr['name']) ?></strong> <span class="muted small mono"><?= View::e($k) ?></span></td>
                <td><?= MarketData::expand('{{market:value ' . $k . '}}') ?> <span class="muted small"><?= View::e($sr['unit']) ?></span></td>
                <td class="small"><?= $stale ? '<span class="badge badge-danger">' : '' ?><?= View::e(Format::date($sr['last_date'])) ?><?= $stale ? ' (stale)</span>' : '' ?></td>
                <td class="small"><?= $sr['source'] === MarketData::PRIMARY ? View::e($sr['source']) : '<span class="badge badge-warn">Fallback: ' . View::e($sr['source']) . '</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <?php if ($marketLog): ?><p class="small muted">Last run: <?= nl2br(View::e($marketLog)) ?></p><?php endif; ?>
    <?php if ($user['role'] === 'admin'): ?>
    <form method="post" action="<?= View::e($base) ?>market/refresh"><?= Csrf::field() ?><button class="btn btn-secondary">Refresh market data</button></form>
    <?php endif; ?>
</div>

<?php if ($noHomepage && $user['role'] === 'admin'): ?>
    <p class="muted small">Tip: choose which page is the homepage in <a href="<?= View::e($base) ?>settings/">Settings</a>.</p>
<?php endif; ?>
