<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Format;

/**
 * Data the site processes and shows (Content → Data): one row per figure in `datasets`, history in `dataset_points`.
 * Pages never hard-code these numbers; they use placeholders, so updating a dataset (by hand now, by bin/cron.php
 * later) updates every page that shows it.
 *
 *   {{data:cape}}               value with unit:            36,4<small>×</small>
 *   {{data:cape prev}}          previous value with unit:   36,4 ×
 *   {{data:cape number}}        bare number (style="--value: N")
 *   {{data:cape zone}}          green | amber | red (class is-{{data:cape zone}})
 *   {{data:cape badge}}         <span class="badge …">Rdeče območje</span>
 *   {{data:cape note}}          context line under the value
 *   {{data:cape source}}        sources line: <strong>name</strong> · links · date label
 *   {{data:cape date}}          date label ("Datum podatka: 20. novembra 2026")
 *   {{data:table temp-us 2y}}   history <table> for <figure class="chart"> (1y 2y 3y 5y all)
 *   {{data:range temp-us 2y}}   "najnižje 54, najvišje 90"
 *   {{data:reviewed semafor}}   date of the last update in a collection (30. novembra 2026); "short" → 30. 11. 2026
 *
 * Unknown keys render "-" so a typo never breaks a page.
 */
final class Datasets
{
    public const COLLECTIONS = ['semafor' => 'Tržni semafor'];
    public const ZONES = ['green' => ['Zeleno območje', 'badge--success'], 'amber' => ['Rumeno območje', 'badge--warning'], 'red' => ['Rdeče območje', 'badge--error']];
    /** frequency => [admin label, data older than this many days is stale] */
    public const FREQUENCIES = ['daily' => ['Daily', 7], 'weekly' => ['Weekly', 10], 'monthly' => ['Monthly', 75], 'quarterly' => ['Quarterly', 200]];
    /** A collection reviewed weekly is overdue after this many days. */
    public const REVIEW_DAYS = 8;

    private const MONTHS = ['januarja', 'februarja', 'marca', 'aprila', 'maja', 'junija', 'julija', 'avgusta', 'septembra', 'oktobra', 'novembra', 'decembra'];

    /** @var array<string, array>|null */
    private static ?array $all = null;

    /** @return array<string, array> dkey => row, in collection/position order */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (Database::connection()->query('SELECT * FROM datasets ORDER BY collection, position, id')->fetchAll() as $r) {
                self::$all[$r['dkey']] = $r;
            }
        }
        return self::$all;
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function forget(): void
    {
        self::$all = null;
    }

    /** @return list<array{date: string, value: float}> oldest first */
    public static function points(int $id, ?string $from = null): array
    {
        $s = Database::connection()->prepare('SELECT d AS date, value FROM dataset_points WHERE dataset_id = ? AND d >= ? ORDER BY d');
        $s->execute([$id, $from ?? '1900-01-01']);
        return array_map(fn($r) => ['date' => $r['date'], 'value' => (float) $r['value']], $s->fetchAll());
    }

    // ------------------------------------------------------------------ formatting

    /** 36.4 → "36,4"; signed → "+0,25"; negatives use the typographic minus "–". */
    public static function number(?float $v, array $d): string
    {
        if ($v === null) {
            return '-';
        }
        $sign = $v < 0 ? '–' : ((int) $d['signed'] && $v > 0 ? '+' : '');
        return $sign . Format::number(abs($v), (int) $d['decimals']);
    }

    /** Zone of a temperature (0-100): green < 45, amber 45-74, red 75+ (design system: gauge). */
    public static function zone(array $d): ?string
    {
        if ($d['kind'] === 'temperature' && $d['value'] !== null) {
            $v = (float) $d['value'];
            return $v >= 75 ? 'red' : ($v >= 45 ? 'amber' : 'green');
        }
        return $d['zone'] ?: null;
    }

    /** "2026-11-30" → "30. novembra 2026" (short: "30. 11. 2026"). */
    public static function longDate(?string $date, bool $short = false): string
    {
        if (!$date) {
            return '-';
        }
        $t = strtotime(substr($date, 0, 10));
        return $short ? date('j. n. Y', $t) : date('j', $t) . '. ' . self::MONTHS[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
    }

    public static function dateLabel(array $d): string
    {
        return $d['date_label'] !== '' ? $d['date_label'] : ($d['data_date'] ? 'Datum podatka: ' . self::longDate($d['data_date']) : '');
    }

    /**
     * Freshness for the admin list: [state, text]. state: ok | stale | missing.
     * Stale = the data itself is older than its frequency allows (the source has newer data, or the update did not run).
     */
    public static function status(array $d): array
    {
        if ($d['value'] === null) {
            return ['missing', 'No value'];
        }
        if (!$d['data_date']) {
            return ['ok', 'No data date'];
        }
        $max = self::FREQUENCIES[$d['frequency']][1] ?? 10;
        $age = (int) floor((time() - strtotime($d['data_date'])) / 86400);
        return $age > $max ? ['stale', "Data is {$age} days old (max {$max})"] : ['ok', "{$age} days old"];
    }

    /** Last update of a collection (max updated_at), as the review date shown on the page. */
    public static function reviewed(string $collection): ?string
    {
        $dates = array_column(array_filter(self::all(), fn($d) => $d['collection'] === $collection), 'updated_at');
        return $dates ? max($dates) : null;
    }

    // ------------------------------------------------------------------ content placeholders

    public static function expand(string $html): string
    {
        if (!str_contains($html, '{{data:')) {
            return $html;
        }
        return preg_replace_callback('/\{\{data:([a-z0-9-]+)(?:\s+([^}]*))?\}\}/i', function ($m) {
            $args = preg_split('/\s+/', trim($m[2] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            try {
                return match ($m[1]) {
                    'table' => self::tableHtml($args[0] ?? '', $args[1] ?? '2y'),
                    'range' => self::rangeHtml($args[0] ?? '', $args[1] ?? '2y'),
                    'reviewed' => self::longDate(self::reviewed($args[0] ?? ''), in_array('short', $args, true)),
                    default => self::field($m[1], $args[0] ?? 'value'),
                };
            } catch (\Throwable) {
                return '-';
            }
        }, $html) ?? $html;
    }

    private static function field(string $key, string $field): string
    {
        $d = self::get($key);
        if (!$d) {
            return '-';
        }
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $v = $d['value'] === null ? null : (float) $d['value'];
        $p = $d['prev_value'] === null ? null : (float) $d['prev_value'];
        $unit = (string) $d['unit'];
        $zone = self::zone($d);
        return match ($field) {
            'value' => self::number($v, $d) . ($unit !== '' && $v !== null ? '<small>' . $e($unit) . '</small>' : ''),
            'prev' => self::number($p, $d) . ($unit !== '' && $p !== null ? ' ' . $e($unit) : ''),
            'number' => $v === null ? '0' : (string) round($v, (int) $d['decimals']),
            'zone' => $zone ?? 'muted',
            'badge' => $zone ? '<span class="badge ' . self::ZONES[$zone][1] . '">' . self::ZONES[$zone][0] . '</span>' : '',
            'note' => $e((string) $d['note']),
            'date' => $e(self::dateLabel($d)),
            // Sources are written by signed-in staff in Content → Data (trusted HTML: links).
            'source' => '<strong>' . $e((string) $d['name']) . '</strong>' . ($d['sources'] !== '' ? ' · ' . $d['sources'] : '')
                . (self::dateLabel($d) !== '' ? ' · ' . $e(self::dateLabel($d)) : ''),
            default => '-',
        };
    }

    private static function since(string $period, ?string $end): string
    {
        $end ??= date('Y-m-d');
        return match ($period) {
            'all' => '1900-01-01',
            '1y' => date('Y-m-d', strtotime('-1 year +1 day', strtotime($end))),
            '3y' => date('Y-m-d', strtotime('-3 years +1 day', strtotime($end))),
            '5y' => date('Y-m-d', strtotime('-5 years +1 day', strtotime($end))),
            default => date('Y-m-d', strtotime('-2 years +1 day', strtotime($end))),
        };
    }

    private static function periodPoints(string $key, string $period): array
    {
        $d = self::get($key);
        if (!$d) {
            return [null, []];
        }
        $last = Database::connection()->prepare('SELECT MAX(d) FROM dataset_points WHERE dataset_id = ?');
        $last->execute([$d['id']]);
        return [$d, self::points((int) $d['id'], self::since($period, $last->fetchColumn() ?: null))];
    }

    private static function tableHtml(string $key, string $period): string
    {
        [$d, $pts] = self::periodPoints($key, $period);
        if (!$d || !$pts) {
            return '<!-- data:table: no data -->';
        }
        $col = $d['kind'] === 'temperature' ? 'Temperatura' : htmlspecialchars((string) $d['name'], ENT_QUOTES, 'UTF-8');
        $h = "<table>\n<thead><tr><th>" . ($d['frequency'] === 'weekly' ? 'Teden' : 'Datum') . "</th><th>{$col}</th></tr></thead>\n<tbody>\n";
        foreach ($pts as $p) {
            $h .= '<tr><td>' . $p['date'] . '</td><td>' . str_replace('.', ',', (string) round($p['value'], (int) $d['decimals'])) . '</td></tr>';
        }
        return $h . "\n</tbody>\n</table>";
    }

    private static function rangeHtml(string $key, string $period): string
    {
        [$d, $pts] = self::periodPoints($key, $period);
        if (!$d || !$pts) {
            return '-';
        }
        $vals = array_column($pts, 'value');
        return 'najnižje ' . self::number(min($vals), ['signed' => 0] + $d) . ', najvišje ' . self::number(max($vals), ['signed' => 0] + $d);
    }

    // ------------------------------------------------------------------ admin

    /**
     * Where data is shown: token => pages [id, title, path, status]. Tokens: dataset keys ({{data:…}}), "market:KEY" or
     * "market" ({{market:…}}) and "calc:NAME" (data-calc calculators that read a JSON file).
     * @return array<string, list<array>>
     */
    public static function usage(): array
    {
        $rows = Database::connection()->query(
            "SELECT id, title, path, status, body FROM content WHERE body LIKE '%{{data:%' OR body LIKE '%{{market:%' OR body LIKE '%data-calc%' ORDER BY title"
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $page = ['id' => (int) $r['id'], 'title' => $r['title'], 'path' => $r['path'], 'status' => $r['status']];
            $tokens = [];
            preg_match_all('/\{\{data:(?:(?:table|range)\s+)?([a-z0-9-]+)/i', $r['body'], $m);
            $tokens = array_merge($tokens, $m[1]);
            if (preg_match_all('/\{\{data:reviewed\s+([a-z0-9-]+)/i', $r['body'], $m)) {
                foreach ($m[1] as $c) {
                    $tokens = array_merge($tokens, array_keys(array_filter(self::all(), fn($d) => $d['collection'] === $c)));
                }
            }
            if (preg_match_all('/\{\{market:[a-z]+(?:\s+([^}\s]*))?/', $r['body'], $m)) {
                $tokens[] = 'market';
                foreach ($m[1] as $arg) {
                    foreach (explode(',', $arg) as $k) {
                        if (preg_match('/^([A-Z0-9]+)/', $k, $km)) {
                            $tokens[] = 'market:' . $km[1];
                        }
                    }
                }
            }
            preg_match_all('/data-calc="([a-z0-9-]+)"/', $r['body'], $m);
            foreach ($m[1] as $c) {
                $tokens[] = 'calc:' . $c;
            }
            foreach (array_unique($tokens) as $t) {
                $map[$t][] = $page;
            }
        }
        return $map;
    }

    /** Save a dataset edited in Content → Data and record the value in its history (one point per data date). */
    public static function save(int $id, array $f, int $userId): void
    {
        $db = Database::connection();
        $db->prepare('UPDATE datasets SET name = ?, unit = ?, decimals = ?, signed = ?, value = ?, prev_value = ?, zone = ?, note = ?,
                      data_date = ?, date_label = ?, sources = ?, frequency = ?, update_mode = ?, updated_at = UTC_TIMESTAMP(), updated_by = ? WHERE id = ?')
            ->execute([$f['name'], $f['unit'], $f['decimals'], $f['signed'], $f['value'], $f['prev_value'], $f['zone'], $f['note'],
                       $f['data_date'], $f['date_label'], $f['sources'], $f['frequency'], $f['update_mode'], $userId, $id]);
        if ($f['value'] !== null && $f['data_date']) {
            $db->prepare('INSERT INTO dataset_points (dataset_id, d, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
                ->execute([$id, $f['data_date'], $f['value']]);
        }
        self::forget();
    }
}
