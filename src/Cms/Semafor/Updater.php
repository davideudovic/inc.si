<?php
declare(strict_types=1);

namespace App\Cms\Semafor;

use App\Cms\Datasets;
use App\Core\Database;
use App\Core\Settings;

/**
 * Keeps Tržni semafor current (bin/cron.php, every 6 hours): fetches the sources, computes every indicator for today and
 * for a week ago ("prejšnji teden"), writes them to Content → Data and adds this week's temperatures to the chart
 * history (missing weeks are computed for their Monday). Datasets switched to "By hand" in Content → Data are left alone.
 * An indicator whose source fails keeps its last value and shows the error in Content → Data.
 */
final class Updater
{
    private const EVERY_HOURS = 6;

    public static function updateIfDue(): ?array
    {
        $last = (string) Settings::get('semafor_last_run');
        if ($last !== '' && strtotime($last . ' UTC') > time() - self::EVERY_HOURS * 3600) {
            return null;
        }
        return self::run();
    }

    /** @return array{ok: bool, log: list<string>} */
    public static function run(?string $today = null, bool $offline = false): array
    {
        $today ??= gmdate('Y-m-d');
        $src = new Sources($offline);
        $ind = new Indicators($src);
        $now = $ind->all($today);
        $prev = $ind->all(date('Y-m-d', strtotime("{$today} -7 days")));
        $db = Database::connection();
        $rows = Datasets::all();
        $log = [];
        $updated = 0;

        $set = $db->prepare("UPDATE datasets SET value = ?, prev_value = ?, zone = ?, note = ?, data_date = ?, date_label = ?, last_error = '',
                             update_mode = 'auto', updated_at = UTC_TIMESTAMP(), updated_by = NULL WHERE id = ?");
        $fail = $db->prepare('UPDATE datasets SET last_error = ? WHERE id = ?');
        $point = $db->prepare('INSERT INTO dataset_points (dataset_id, d, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');

        foreach ($now as $key => $r) {
            $d = $rows[$key] ?? null;
            if (!$d || $d['update_mode'] === 'manual') {
                continue; // not in Data, or switched to "By hand" in Content → Data
            }
            if (isset($r['error'])) {
                $fail->execute([mb_substr($r['error'], 0, 500), $d['id']]);
                $log[] = "{$key}: FAILED {$r['error']} (kept " . ($d['data_date'] ?: 'old value') . ')';
                continue;
            }
            $p = $prev[$key]['value'] ?? null;
            $set->execute([round($r['value'], 8), $p === null ? null : round($p, 8), $r['zone'], $r['note'], $r['date'], $r['label'], $d['id']]);
            $point->execute([$d['id'], $r['date'], round($r['value'], 8)]);
            $updated++;
        }

        // Temperatures: one point per week (Monday); the current week's point moves with the data until the week ends.
        $monday = date('Y-m-d', strtotime("{$today} -" . ((int) date('N', strtotime($today)) - 1) . ' days'));
        foreach (Indicators::MARKETS as $market => $_) {
            $d = $rows[$market] ?? null;
            if (!$d) {
                continue;
            }
            $s = $db->prepare('SELECT MAX(d) FROM dataset_points WHERE dataset_id = ?');
            $s->execute([$d['id']]);
            $lastPoint = (string) $s->fetchColumn();
            // Weeks missing since the last point (cron was off): compute them as of their Monday.
            for ($w = $lastPoint ? date('Y-m-d', strtotime("{$lastPoint} +7 days")) : $monday; $w < $monday; $w = date('Y-m-d', strtotime("{$w} +7 days"))) {
                $t = Indicators::temperatures($ind->all($w))[$market] ?? null;
                if ($t !== null) {
                    $point->execute([$d['id'], $w, $t]);
                    $log[] = "{$market}: week {$w} = {$t} (added)";
                }
            }
        }
        $temps = Indicators::temperatures($now);
        foreach ($temps as $market => $t) {
            $d = $rows[$market] ?? null;
            if (!$d || $d['update_mode'] === 'manual') {
                continue;
            }
            if ($t === null) {
                $fail->execute(['An indicator of this market has no data', $d['id']]);
                $log[] = "{$market}: not computed (an indicator is missing)";
                continue;
            }
            $s = $db->prepare('SELECT value FROM dataset_points WHERE dataset_id = ? AND d < ? ORDER BY d DESC LIMIT 1');
            $s->execute([$d['id'], $monday]);
            $p = $s->fetchColumn();
            $set->execute([$t, $p === false ? null : (float) $p, null, Indicators::temperatureLabel($t), $today, '', $d['id']]);
            $point->execute([$d['id'], $monday, $t]);
            $updated++;
        }
        Datasets::forget();

        foreach ($src->errors as $name => $e) {
            $log[] = "source {$name}: {$e} (used the last good copy)";
        }
        array_unshift($log, "{$updated} values updated; temperatures " . implode(' / ', array_map(fn($t) => $t ?? '-', $temps)));
        Settings::save(['semafor_last_run' => gmdate('Y-m-d H:i:s'), 'semafor_log' => implode("\n", $log)]);
        return ['ok' => !array_filter($now, fn($r) => isset($r['error'])), 'log' => $log];
    }
}
