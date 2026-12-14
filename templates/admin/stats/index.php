<?php use App\Core\{View, Format}; use App\Cms\Stats;
$pct = static fn(int $n, int $total) => $total ? round($n / $total * 100) . ' %' : '-';
$sum = static fn(array $rows, string $k) => array_sum(array_map('intval', array_column($rows, $k)));
?>
<div class="page-head">
    <h1>Statistics</h1>
    <nav class="seg" aria-label="Period">
        <?php foreach (Stats::PERIODS as $k => [, $label]): ?>
            <a class="btn btn-sm <?= $k === $period ? 'btn-primary' : 'btn-secondary' ?>" href="?period=<?= $k ?>" <?= $k === $period ? 'aria-current="page"' : '' ?>><?= View::e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</div>
<?php $statsTab = 'overview'; include __DIR__ . '/_tabs.php'; ?>
<p class="muted small"><?php if ($day): ?><strong><?= View::e(date('j. n. Y', strtotime($day))) ?><?= $period === 'today' ? ', so far' : '' ?>.</strong> <?php endif; ?>People only: bots are counted separately at the bottom. No cookies are used for counting, so a visitor is recognised for one day
    (someone who comes on three days counts as three visitors). Signed-in admin users are not counted.</p>

<div class="stats-row">
    <div class="stat"><strong><?= Format::number((int) $summary['views']) ?></strong><span>Page views</span></div>
    <div class="stat"><strong><?= Format::number((int) $summary['visitors']) ?></strong><span>Visitors (per day)</span></div>
    <div class="stat"><strong><?= Format::number((int) $summary['sessions']) ?></strong><span>Sessions</span></div>
    <div class="stat"><strong><?= Stats::duration($summary['avg_s'] !== null ? (int) $summary['avg_s'] : null) ?></strong><span>Avg. time on page</span></div>
    <div class="stat"><strong><?= View::e((string) $summary['pages_per_session']) ?></strong><span>Pages per session</span></div>
    <div class="stat"><strong><?= (int) $summary['single_pct'] ?> %</strong><span>One-page sessions</span></div>
</div>

<div class="card stats-card">
    <h2><?= $day ? 'Per hour' : 'Per day' . (Stats::PERIODS[$period][0] > 90 || !Stats::PERIODS[$period][0] ? ', last ' . count($chart) . ' days' : '') ?></h2>
    <?php $chartDays = $chart; $chartHourly = (bool) $day; include __DIR__ . '/_chart.php'; ?>
</div>

<div class="card" id="pages">
    <h2>Most viewed pages</h2>
    <?php if (!$pages): ?><p class="muted">No views in this period.</p><?php else: ?>
    <table class="table">
        <thead><tr><th>#</th><th>Page</th><th class="num">Views</th><th class="num">Visitors</th><th class="num">Avg. time</th></tr></thead>
        <tbody>
        <?php foreach ($pages as $i => $pg): ?>
            <tr><td class="muted"><?= $i + 1 ?></td>
                <td><?= $pg['content_id'] ? '<a href="' . View::e($base) . 'content/' . (int) $pg['content_id'] . '/edit/">' . View::e($pg['title'] ?: $pg['path']) . '</a>' : View::e($pg['title'] ?: $pg['path']) ?>
                    <br><a class="mono small muted" href="<?= View::e($pg['path']) ?>" target="_blank" rel="noopener"><?= View::e($pg['path']) ?></a></td>
                <td class="num"><?= Format::number((int) $pg['views']) ?></td><td class="num"><?= Format::number((int) $pg['visitors']) ?></td>
                <td class="num"><?= Stats::duration($pg['avg_s'] !== null ? (int) $pg['avg_s'] : null) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<div class="card" id="feedback">
    <h2>Reader feedback</h2>
    <?php if (!$votes): ?><p class="muted">No likes or dislikes under articles in this period.</p><?php else: ?>
    <table class="table">
        <thead><tr><th>Article</th><th>Author</th><th class="num">Likes</th><th class="num">Dislikes</th><th class="num">Liked</th></tr></thead>
        <tbody>
        <?php foreach ($votes as $v): ?>
            <tr><td><a href="<?= View::e($base) ?>content/<?= (int) $v['id'] ?>/edit/"><?= View::e($v['title']) ?></a><br><a class="mono small muted" href="<?= View::e($v['path']) ?>" target="_blank" rel="noopener"><?= View::e($v['path']) ?></a></td>
                <td class="small"><?= View::e((string) ($v['author'] ?? '-')) ?></td>
                <td class="num"><?= Format::number((int) $v['likes']) ?></td><td class="num"><?= Format::number((int) $v['dislikes']) ?></td>
                <td class="num"><?= \App\Cms\Votes::share((int) $v['likes'], (int) $v['dislikes']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <p class="help">Buttons "Vam je bil članek všeč?" under every article. One vote per reader, article and day; readers don't see the counts.</p>
</div>

<div class="grid-2 align-start">
    <div class="card">
        <h2>Where visitors come from</h2>
        <?php $total = $sum($sources, 'sessions'); if (!$sources): ?><p class="muted">No data.</p><?php else: ?>
        <table class="table"><thead><tr><th>Source</th><th class="num">Sessions</th><th class="num">Share</th></tr></thead><tbody>
            <?php foreach ($sources as $r): ?><tr><td><?= View::e($r['source']) ?></td><td class="num"><?= Format::number((int) $r['sessions']) ?></td><td class="num"><?= $pct((int) $r['sessions'], $total) ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <p class="help">Search = Google, Bing ...; AI assistants = ChatGPT, Perplexity, Claude, Gemini, Copilot, Grok; Direct = typed address, bookmark or an app that hides the source.</p>
        <?php endif; ?>
        <?php if ($referrers): ?>
        <h3>Referring sites</h3>
        <table class="table"><tbody>
            <?php foreach ($referrers as $r): ?><tr><td class="mono small"><?= View::e($r['host']) ?></td><td class="small muted"><?= View::e($r['source']) ?></td><td class="num"><?= Format::number((int) $r['sessions']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
        <?php if ($campaigns): ?>
        <h3>Campaigns (UTM)</h3>
        <table class="table"><thead><tr><th>Source / medium</th><th>Campaign</th><th class="num">Sessions</th></tr></thead><tbody>
            <?php foreach ($campaigns as $r): ?><tr><td class="small"><?= View::e($r['utm_source'] . ' / ' . ($r['utm_medium'] ?? '-')) ?></td><td class="small"><?= View::e((string) $r['utm_campaign']) ?></td><td class="num"><?= Format::number((int) $r['sessions']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Devices</h2>
        <?php foreach (['Device' => $devices, 'Browser' => $browsers, 'System' => $systems] as $h => $rows): $t = $sum($rows, 'visitors'); ?>
            <table class="table"><thead><tr><th><?= $h ?></th><th class="num">Visitors</th><th class="num">Share</th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?><tr><td><?= View::e($h === 'Device' ? ucfirst((string) $r['label']) : (string) $r['label']) ?></td><td class="num"><?= Format::number((int) $r['visitors']) ?></td><td class="num"><?= $pct((int) $r['visitors'], $t) ?></td></tr><?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="3" class="muted">No data.</td></tr><?php endif; ?>
            </tbody></table>
        <?php endforeach; ?>
        <h3>New and returning</h3>
        <?php $c = (int) $returning['consented']; ?>
        <p class="small"><?= $c ? Format::number((int) $returning['returning_n']) . ' of ' . Format::number($c) . ' visitors who allowed analytics cookies had been here on an earlier day (' . $pct((int) $returning['returning_n'], $c) . ').' : 'No visitor with analytics consent yet.' ?>
            <span class="muted">Only these visitors can be recognised across days.</span></p>
    </div>
</div>

<div class="card" id="bots">
    <h2>Bots <span class="badge"><?= Format::number($botTotal) ?> requests</span></h2>
    <p class="help">Not included above. Search engines and AI crawlers decide how the site appears in Google and in AI assistants; "user request" = an assistant fetched the page because someone asked about it.</p>
    <?php if (!$bots): ?><p class="muted">No bots recorded in this period.</p><?php else: ?>
    <table class="table">
        <thead><tr><th>Bot</th><th>Type</th><th class="num">Requests</th><th class="num">Pages</th><th>Most requested</th></tr></thead>
        <tbody>
        <?php foreach ($bots as $b): ?>
            <tr><td><?= View::e($b['bot']) ?></td><td class="small"><?= View::e(['search' => 'Search engine', 'ai' => 'AI', 'seo' => 'SEO tool', 'social' => 'Link preview', 'monitor' => 'Monitoring', 'automated' => 'Automated', 'other' => 'Other'][$b['kind']] ?? $b['kind']) ?></td>
                <td class="num"><?= Format::number((int) $b['hits']) ?></td><td class="num"><?= Format::number((int) $b['pages']) ?></td><td class="mono small"><?= View::e((string) $b['top_path']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
