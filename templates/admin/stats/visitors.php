<?php use App\Core\{View, Format, Settings, Csrf, IpRules}; use App\Cms\Stats;
$myIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$tz = new DateTimeZone(Settings::get('timezone') ?: 'Europe/Ljubljana');
$at = static fn(int $ts, string $f = 'H:i:s') => (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format($f);
$today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
$dayLabel = static function (int $ts) use ($at, $today, $tz): string {
    $d = $at($ts, 'Y-m-d');
    if ($d === $today) return 'Today';
    if ($d === (new DateTimeImmutable('yesterday', $tz))->format('Y-m-d')) return 'Yesterday';
    return $at($ts, 'j. n. Y');
};
?>
<div class="page-head"><h1>Statistics</h1></div>
<p class="muted small">The latest <?= count($sessions) ?> visits (sessions), newest first. A session ends after 30 minutes without a new page. End = the last page view plus the time spent on it.
    No cookies are used, so a visitor is recognised only within one day: the same person tomorrow is a new visitor. Bots, signed-in admin users and Notrack IPs are not included.
    IP addresses are recorded from 14. 12. 2026.</p>
<form method="post" action="<?= View::e($base) ?>404/blacklist" id="nf-blacklist" hidden>
    <?= Csrf::field() ?>
    <input type="hidden" name="path" value="">
    <input type="hidden" name="back" value="visitors">
</form>

<?php if (!$sessions): ?>
    <div class="empty">No visits recorded yet.</div>
<?php else: ?>
<table class="table sessions-table">
    <thead><tr><th>Day</th><th>Start</th><th>End</th><th class="num">Duration</th><th class="num">Pages</th><th>IP address</th><th>Source</th><th>Device</th><th>Pages visited</th></tr></thead>
    <tbody>
    <?php $lastDay = null; foreach ($sessions as $s): $d = $dayLabel($s['start']); ?>
        <tr>
            <td class="small nowrap<?= $d === $lastDay ? ' muted' : '' ?>"><?= View::e($d) ?></td>
            <td class="small nowrap"><?= $at($s['start']) ?></td>
            <td class="small nowrap"><?= $s['active'] ? '<span class="badge badge-success">Active now</span>' : $at($s['end']) ?></td>
            <td class="num small nowrap"><?= Stats::duration($s['duration']) ?></td>
            <td class="num"><?= count($s['pages']) ?></td>
            <td class="small nowrap"><?php if ($s['ip']): ?><span class="mono"><?= View::e($s['ip']) ?></span><br>
                <?php if (IpRules::isBlocked($s['ip'])): ?><span class="badge badge-danger">Blacklisted</span>
                <?php elseif ($s['ip'] === $myIp): ?><span class="badge">Your IP</span>
                <?php else: ?><button type="submit" form="nf-blacklist" name="ip" value="<?= View::e($s['ip']) ?>" class="btn-link danger small" data-blacklist="<?= View::e($s['pages'][0]['path']) ?>">Add to blacklist</button><?php endif; ?>
                <?php else: ?><span class="muted">-</span><?php endif; ?></td>
            <td class="small"><?= View::e($s['source']) ?><?php if ($s['referrer'] || $s['campaign']): ?><br><span class="muted"><?= View::e((string) ($s['campaign'] ?: $s['referrer'])) ?></span><?php endif; ?></td>
            <td class="small nowrap"><?= View::e(ucfirst($s['device'])) ?><br><span class="muted"><?= View::e(trim($s['browser'] . ' · ' . $s['os'], ' ·')) ?></span></td>
            <td class="small">
                <details class="session-pages">
                    <summary title="Visitor <?= View::e(substr($s['visitor'], 0, 6)) ?>"><span class="mono"><?= View::e($s['pages'][0]['path']) ?></span><?= count($s['pages']) > 1 ? ' <span class="muted">→ ' . (count($s['pages']) - 1) . ' more</span>' : '' ?></summary>
                    <ol>
                    <?php foreach ($s['pages'] as $p): ?>
                        <li><span class="muted nowrap"><?= $at($p['at']) ?></span>
                            <?= $p['content_id'] ? '<a href="' . View::e($base) . 'content/' . (int) $p['content_id'] . '/edit/">' . View::e($p['title'] ?: $p['path']) . '</a>' : View::e($p['title'] ?: $p['path']) ?>
                            <span class="mono muted"><?= View::e($p['path']) ?></span>
                            <span class="muted">· <?= Stats::duration($p['engaged_s'] ?: null) ?></span></li>
                    <?php endforeach; ?>
                    </ol>
                </details>
            </td>
        </tr>
    <?php $lastDay = $d; endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
