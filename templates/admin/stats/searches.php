<?php use App\Core\{View, Format, Settings, Csrf, IpRules}; use App\Cms\Stats;
/** Statistics → Searches: what visitors searched on /iskanje, and from which IP. */
$myIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$tz = new DateTimeZone(Settings::get('timezone') ?: 'Europe/Ljubljana');
$at = static fn(string $utc, string $f = 'j. n. Y H:i') => (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz)->format($f);
$ipCell = static function (?string $ip, string $phrase) use ($myIp): string {
    if (!$ip) return '<span class="muted">-</span>';
    $h = '<span class="mono">' . View::e($ip) . '</span> ';
    if (IpRules::isBlocked($ip)) return $h . '<span class="badge badge-danger">Blacklisted</span>';
    if ($ip === $myIp) return $h . '<span class="badge">Your IP</span>';
    return $h . '<button type="submit" form="nf-blacklist" name="ip" value="' . View::e($ip) . '" class="btn-link danger small" data-blacklist="' . View::e($phrase) . '">Add to blacklist</button>';
};
$searchUrl = static fn(string $q) => '/iskanje?q=' . rawurlencode($q);
?>
<div class="page-head">
    <h1>Statistics</h1>
    <nav class="seg" aria-label="Period">
        <?php foreach (Stats::PERIODS as $k => [, $label]): ?>
            <a class="btn btn-sm <?= $k === $period ? 'btn-primary' : 'btn-secondary' ?>" href="?period=<?= $k ?>" <?= $k === $period ? 'aria-current="page"' : '' ?>><?= View::e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</div>
<p class="muted small">Searches on the site (<a href="/iskanje" target="_blank" rel="noopener">/iskanje</a>) with the IP address that searched. Phrases are grouped without case and diacritics ("Naložbe" = "nalozbe").
    Not recorded: bots, signed-in admin users, Notrack IPs (Settings → IPs), further result pages, and the same IP repeating a phrase within 10 minutes. Recorded from 16. 12. 2026.</p>
<form method="post" action="<?= View::e($base) ?>404/blacklist" id="nf-blacklist" hidden>
    <?= Csrf::field() ?>
    <input type="hidden" name="path" value="">
    <input type="hidden" name="back" value="searches">
    <input type="hidden" name="period" value="<?= View::e($period) ?>">
</form>

<div class="stats-row">
    <div class="stat"><strong><?= Format::number($summary['searches']) ?></strong><span>Searches</span></div>
    <div class="stat"><strong><?= Format::number($summary['phrases']) ?></strong><span>Different phrases</span></div>
    <div class="stat"><strong><?= Format::number($summary['ips']) ?></strong><span>IP addresses</span></div>
    <div class="stat"><strong><?= Format::number($summary['empty']) ?></strong><span>Without results</span></div>
</div>

<?php if (!$latest): ?>
    <div class="empty">No searches in this period.</div>
<?php else: ?>
<div class="card">
    <h2>Most searched phrases</h2>
    <p class="muted small">"No results" means visitors look for something the site doesn't have yet: a topic for a new article or page.</p>
    <table class="table">
        <thead><tr><th>#</th><th>Phrase</th><th class="num">Searches</th><th class="num">Results</th><th>IP addresses</th><th>Last searched</th></tr></thead>
        <tbody>
        <?php foreach ($phrases as $i => $p): $ips = array_values(array_filter(explode(',', (string) $p['ip_list']))); $more = (int) $p['ips'] - count($ips); ?>
            <tr>
                <td class="muted"><?= $i + 1 ?></td>
                <td><a href="<?= View::e($searchUrl($p['query'])) ?>" target="_blank" rel="noopener"><?= View::e($p['query']) ?></a></td>
                <td class="num"><?= Format::number((int) $p['searches']) ?></td>
                <td class="num"><?= (int) $p['results'] ? Format::number((int) $p['results']) : '<span class="badge badge-warn">No results</span>' ?></td>
                <td class="small"><?php foreach ($ips as $ip): ?><span class="mono"><?= View::e($ip) ?></span><?= IpRules::isBlocked($ip) ? ' <span class="badge badge-danger">Blacklisted</span>' : '' ?><br><?php endforeach; ?>
                    <?= $more > 0 ? '<span class="muted">+ ' . $more . ' more</span>' : '' ?></td>
                <td class="small nowrap"><?= View::e($at($p['last_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Latest searches</h2>
    <p class="muted small">The latest <?= count($latest) ?> in this period, newest first.</p>
    <table class="table">
        <thead><tr><th>Time</th><th>Phrase</th><th class="num">Results</th><th>IP address</th><th>Searched from</th></tr></thead>
        <tbody>
        <?php foreach ($latest as $r): ?>
            <tr>
                <td class="small nowrap"><?= View::e($at($r['created_at'])) ?></td>
                <td><a href="<?= View::e($searchUrl($r['query'])) ?>" target="_blank" rel="noopener"><?= View::e($r['query']) ?></a></td>
                <td class="num"><?= (int) $r['results'] ? Format::number((int) $r['results']) : '<span class="badge badge-warn">0</span>' ?></td>
                <td class="small nowrap"><?= $ipCell($r['ip'], $r['query']) ?></td>
                <td class="small"><?= $r['referrer'] ? '<span class="mono muted">' . View::e($r['referrer']) . '</span>' : '<span class="muted">-</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
