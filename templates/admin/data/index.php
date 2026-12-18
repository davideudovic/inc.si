<?php use App\Core\{View, Format, Csrf};
use App\Cms\{Datasets, MarketData};
$pages = function (array $list) use ($base): string {
    if (!$list) {
        return '<span class="muted">Not used</span>';
    }
    return implode(', ', array_map(fn($p) => '<a href="' . View::e($base) . 'content/' . (int) $p['id'] . '/edit/">' . View::e($p['path']) . '</a>'
        . ($p['status'] !== 'published' ? ' <span class="badge">Draft</span>' : ''), $list));
};
$state = fn(array $st) => match ($st[0]) {
    'stale' => '<span class="badge badge-danger" title="' . View::e($st[1]) . '">Stale</span>',
    'missing' => '<span class="badge badge-danger">No value</span>',
    default => '<span class="badge badge-success" title="' . View::e($st[1]) . '">Current</span>',
};
$zoneBadge = fn(?string $z) => $z ? '<span class="badge ' . ['green' => 'badge-success', 'amber' => 'badge-warn', 'red' => 'badge-danger'][$z] . '">' . View::e(Datasets::ZONES[$z][0]) . '</span>' : '';
?>
<div class="page-head"><h1>Data</h1></div>
<p class="muted">Every figure the site processes and shows on its own pages. Pages do not contain these numbers: they show them with placeholders such as <code>{{data:cape}}</code>, so a change here updates every page at once. "Stale" means the data is older than its publishing frequency allows.</p>

<?php foreach ($groups as $collection => $sections):
    $reviewed = Datasets::reviewed($collection);
    $overdue = $reviewed && strtotime($reviewed . ' UTC') < time() - Datasets::REVIEW_DAYS * 86400; ?>
<div class="card">
    <h2><?= View::e(Datasets::COLLECTIONS[$collection] ?? $collection) ?></h2>
    <p class="small">Last update <?= View::e(Format::date($reviewed, true)) ?> (shown on the page as the review date).
        <?php if ($overdue): ?><span class="badge badge-danger">Not updated for <?= (int) floor((time() - strtotime($reviewed . ' UTC')) / 86400) ?> days</span><?php endif; ?>
        Updated automatically every 6 hours by <code>bin/cron.php</code> from public sources (FRED, Shiller, Coin Metrics, Binance, Coinbase, alternative.me, DefiLlama, Farside, Yahoo, World Bank, LJSE, Eurostat, ECB)<?= $semaforRun ? ', last run ' . View::e(Format::date($semaforRun, true)) : '' ?>. A source that fails keeps the last good value.</p>
    <?php if ($semaforLog): ?><details><summary class="small">Last run log</summary><p class="small mono"><?= nl2br(View::e($semaforLog)) ?></p></details><?php endif; ?>
    <table class="table">
        <thead><tr><th>Indicator</th><th>Value</th><th>Previous</th><th>Zone</th><th>Data date</th><th>Status</th></tr></thead>
        <?php foreach ($sections as $section => $items): ?>
        <tbody>
            <tr><th colspan="6"><?= View::e($section) ?></th></tr>
            <?php foreach ($items as $d): $st = Datasets::status($d); ?>
            <tr>
                <td><a class="strong" href="<?= View::e($base) ?>data/<?= (int) $d['id'] ?>/edit/"><?= View::e($d['name']) ?></a>
                    <br><span class="mono small muted"><?= View::e($d['dkey']) ?></span><?php if ($d['kind'] === 'temperature'): ?> <span class="badge badge-muted">Temperature</span><?php endif; ?></td>
                <td style="white-space: nowrap"><?= Datasets::number($d['value'] === null ? null : (float) $d['value'], $d) ?> <span class="muted small"><?= View::e($d['unit']) ?></span></td>
                <td class="small" style="white-space: nowrap"><?= Datasets::number($d['prev_value'] === null ? null : (float) $d['prev_value'], $d) ?></td>
                <td><?= $zoneBadge(Datasets::zone($d)) ?></td>
                <td class="small" style="white-space: nowrap"><?= $d['data_date'] ? View::e(Format::date($d['data_date'])) : '-' ?>
                    <?php if ($d['date_label'] !== ''): ?><br><span class="muted"><?= View::e($d['date_label']) ?></span><?php endif; ?></td>
                <td><?= $state($st) ?>
                    <?php if ($d['update_mode'] === 'manual'): ?><span class="badge">By hand</span><?php endif; ?>
                    <?php if ($d['last_error'] !== ''): ?><br><span class="badge badge-danger" title="<?= View::e($d['last_error']) ?>">Update failed</span><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>
    </table>
    <?php $used = []; foreach ($sections as $items) { foreach ($items as $d) { foreach ($usage[$d['dkey']] ?? [] as $p) { $used[$p['id']] = $p; } } } ?>
    <p class="small">Used on: <?= $pages(array_values($used)) ?></p>
    <?php if ($collection === 'semafor' && $user['role'] === 'admin'): ?>
    <form method="post" action="<?= View::e($base) ?>data/refresh"><?= Csrf::field() ?><button class="btn btn-secondary">Update Tržni semafor now</button></form>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<div class="card">
    <h2>Live market data</h2>
    <p class="small">Updated automatically every 3 hours by <code>bin/cron.php</code><?= $marketRun ? ', last run ' . View::e(Format::date($marketRun, true)) : '' ?>, from <a href="https://graf.incrementum.si/" target="_blank" rel="noopener">graf.incrementum.si</a> with fallbacks (Binance, Alternative.me, CoinGecko, CBOE, ECB, FRED). Daily history since 2018 in <code>/assets/data/market/daily.json</code>. In content: <code>{{market:value FG}}</code>, <code>{{market:table BTC,GOLD 1y indeks}}</code>.</p>
    <?php if (!$market): ?>
        <p class="alert-warn">No data yet. Use "Refresh market data".</p>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>Series</th><th>Latest value</th><th>Data to</th><th>Source</th><th>Status</th><th>Used on</th></tr></thead>
        <tbody>
        <?php foreach ($market['series'] as $k => $sr): $stale = $sr['last_date'] < gmdate('Y-m-d', strtotime('-5 days')); ?>
            <tr>
                <td><strong><?= View::e($sr['name']) ?></strong> <span class="muted small mono"><?= View::e($k) ?></span></td>
                <td style="white-space: nowrap"><?= MarketData::expand('{{market:value ' . $k . '}}') ?> <span class="muted small"><?= View::e($sr['unit']) ?></span></td>
                <td class="small" style="white-space: nowrap"><?= View::e(Format::date($sr['last_date'])) ?></td>
                <td class="small"><?= $sr['source'] === MarketData::PRIMARY ? View::e($sr['source']) : '<span class="badge badge-warn">Fallback: ' . View::e($sr['source']) . '</span>' ?></td>
                <td><?= $stale ? '<span class="badge badge-danger">Stale</span>' : '<span class="badge badge-success">Current</span>' ?></td>
                <td class="small"><?= $pages($usage['market:' . $k] ?? []) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <?php if ($marketLog): ?><p class="small muted">Last run: <?= nl2br(View::e($marketLog)) ?></p><?php endif; ?>
    <?php if ($user['role'] === 'admin'): ?>
    <form method="post" action="<?= View::e($base) ?>market/refresh"><?= Csrf::field() ?><input type="hidden" name="back" value="data/"><button class="btn btn-secondary">Refresh market data</button></form>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Calculator data</h2>
    <p class="small">JSON files the calculators read in the visitor's browser (<code>public/assets/data</code>). Updated by hand: replace the file and deploy.</p>
    <table class="table">
        <thead><tr><th>Data</th><th>Latest period</th><th>Source</th><th>File changed</th><th>Used on</th></tr></thead>
        <tbody>
        <?php foreach ($files as $f): ?>
            <tr>
                <td><strong><?= View::e($f['name']) ?></strong><br><a class="mono small" href="/assets/data/<?= View::e($f['file']) ?>" target="_blank" rel="noopener"><?= View::e($f['file']) ?></a> <span class="muted small"><?= View::e(Format::bytes($f['size'])) ?></span></td>
                <td class="small" style="white-space: nowrap"><?= $f['exists'] ? View::e($f['latest'] ?: '-') : '<span class="badge badge-danger">File missing</span>' ?></td>
                <td class="small"><?= View::e($f['source']) ?></td>
                <td class="small" style="white-space: nowrap"><?= View::e(Format::date($f['modified'], true)) ?></td>
                <td class="small"><?= $pages($usage['calc:' . $f['calc']] ?? []) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
