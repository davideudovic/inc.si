<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Format;
use App\Core\Settings;

/**
 * Live market data (daily series since 2018-12-17).
 *
 * Primary source: https://graf.incrementum.si (window.CHART_DATA in the page; Incrementum's own data).
 * Only the market series are taken (BTC, GOLD, SP500, FG, VIX, BTCD) - never the strategy series (no strategy content on inc.si).
 * ETH, SOL and BNB are not on graf: they come only from Binance (EUR pairs, daily close; history back to 2018-12-17 or the pair's listing).
 * Fallback per series when graf is down or a series is stale: Binance, Alternative.me, CoinGecko, CBOE, ECB, FRED (key optional).
 * Stored in public/assets/data/market/daily.json by bin/cron.php (every 3 h); content uses placeholders (expand()):
 *
 *   {{market:value FG}}                  latest value              {{market:value BTC.dev200 1}} with decimals
 *   {{market:date}}                      date of the latest data   {{market:source BTC}}
 *   {{market:table BTC,GOLD,SP500 1y indeks}}   <table> for <figure class="chart">; period 1m 3m 6m ytd 1y 3y 5y all; "indeks" = start 100
 *
 * Derived keys: KEY.smaN (moving average), KEY.ratioN (value / smaN, BTC.ratio200 = Mayer multiple),
 * KEY.devN (% from smaN), KEY.chgN (% change over N days).
 */
final class MarketData
{
    public const PRIMARY = 'graf.incrementum.si';
    private const URL = 'https://graf.incrementum.si/';
    private const UA = 'IncrementumSite/1.0 (+https://inc.si)';
    private const STALE_DAYS = 3;
    private const OZ_PER_KG = 32.1507466;

    /** key => [name, unit, default decimals, carries weekends forward (markets closed)] */
    public const SERIES = [
        'BTC'   => ['Bitcoin', 'EUR', 0, false],
        'GOLD'  => ['Fizično zlato', 'EUR/kg', 0, true],
        'SP500' => ['S&P 500', 'točke', 0, true],
        'FG'    => ['Crypto F&G', '0-100', 0, false],
        'VIX'   => ['VIX', '', 1, true],
        'BTCD'  => ['Dominanca BTC', '%', 1, false],
        'ETH'   => ['Ethereum', 'EUR', 0, false],
        'SOL'   => ['Solana', 'EUR', 2, false],
        'BNB'   => ['BNB', 'EUR', 0, false],
    ];

    /** Series not on graf.incrementum.si: key => Binance symbol. Dated like graf's BTC (close of the previous day). */
    public const BINANCE_ONLY = ['ETH' => 'ETHEUR', 'SOL' => 'SOLEUR', 'BNB' => 'BNBEUR'];
    private const FIRST_DATE = '2018-12-17';

    private static ?array $data = null;

    public static function file(): string
    {
        return BASE_PATH . '/public/assets/data/market/daily.json';
    }

    public static function load(): ?array
    {
        if (self::$data === null) {
            $raw = is_file(self::file()) ? file_get_contents(self::file()) : false;
            self::$data = $raw ? (json_decode($raw, true) ?: []) : [];
        }
        return self::$data ?: null;
    }

    /** bin/cron.php: refresh when the last attempt is older than 3 hours. */
    public static function updateIfDue(): ?array
    {
        $last = (string) Settings::get('market_last_run');
        if ($last !== '' && strtotime($last . ' UTC') > time() - 3 * 3600) {
            return null;
        }
        return self::update();
    }

    /** @return array{ok: bool, log: list<string>} */
    public static function update(): array
    {
        $log = [];
        $prev = self::load();
        $graf = null;
        try {
            $graf = self::fetchGraf();
            $log[] = self::PRIMARY . ': ' . count($graf['dates']) . ' days to ' . end($graf['dates']);
        } catch (\Throwable $e) {
            $log[] = self::PRIMARY . ' FAILED: ' . $e->getMessage();
        }
        $base = $graf ?? ($prev ? ['dates' => $prev['dates'], 'series' => array_map(fn($s) => $s['values'], $prev['series'])] : null);
        if (!$base) {
            $base = ['dates' => [], 'series' => array_fill_keys(array_keys(self::SERIES), [])];
        }
        $prevSources = $prev ? array_map(fn($s) => $s['source'], $prev['series']) : [];
        $prevDates = $prev['dates'] ?? [];

        // Map date => value per series, so fallbacks can patch and extend.
        $maps = [];
        $sources = [];
        foreach (self::SERIES as $k => $_) {
            $maps[$k] = [];
            $own = isset(self::BINANCE_ONLY[$k]);
            foreach ($own ? $prevDates : $base['dates'] as $i => $d) {
                $v = $own ? ($prev['series'][$k]['values'][$i] ?? null) : ($base['series'][$k][$i] ?? null);
                if ($v !== null) {
                    $maps[$k][$d] = (float) $v;
                }
            }
            $sources[$k] = $own ? 'Binance (' . self::BINANCE_ONLY[$k] . ')' : ($graf ? self::PRIMARY : ($prevSources[$k] ?? self::PRIMARY));
        }

        // Binance-only series: the missing tail (the whole history the first time).
        foreach (self::BINANCE_ONLY as $k => $symbol) {
            $lastDate = $maps[$k] ? max(array_keys($maps[$k])) : '';
            try {
                $from = $lastDate !== '' ? gmdate('Y-m-d', strtotime("{$lastDate} -3 days")) : self::FIRST_DATE;
                $added = 0;
                foreach (self::binanceHistory($symbol, $from) as $d => $v) {
                    $d = gmdate('Y-m-d', strtotime("{$d} 12:00 UTC +1 day")); // graf dating (as BTC)
                    if ($d >= self::FIRST_DATE && $d <= gmdate('Y-m-d')) {
                        $added += isset($maps[$k][$d]) ? 0 : 1;
                        $maps[$k][$d] = $v;
                    }
                }
                $log[] = "{$k}: Binance {$symbol} added {$added} day(s)";
            } catch (\Throwable $e) {
                $log[] = "{$k}: Binance FAILED: " . $e->getMessage() . ($lastDate ? " (kept data to {$lastDate})" : '');
            }
        }

        $today = gmdate('Y-m-d');
        $staleBefore = gmdate('Y-m-d', strtotime("-" . self::STALE_DAYS . ' days'));
        foreach (self::SERIES as $k => [$name, , , $carry]) {
            if (isset(self::BINANCE_ONLY[$k])) {
                continue;
            }
            $lastDate = $maps[$k] ? max(array_keys($maps[$k])) : '';
            // Markets that close at weekends: allow a longer gap before calling the series stale.
            $limit = $carry ? gmdate('Y-m-d', strtotime('-5 days')) : $staleBefore;
            if ($graf && $lastDate >= $limit) {
                continue;
            }
            try {
                [$src, $points] = self::fallback($k);
                $added = 0;
                foreach ($points as $d => $v) {
                    if ($d > $lastDate && $d <= $today) {
                        $maps[$k][$d] = $v;
                        $added++;
                    }
                }
                if ($added) {
                    $sources[$k] = $src;
                }
                $log[] = "{$k}: " . ($graf ? 'stale on graf' : 'graf unavailable') . ", {$src} added {$added} day(s)";
            } catch (\Throwable $e) {
                $log[] = "{$k}: fallback FAILED: " . $e->getMessage() . ($lastDate ? " (kept data to {$lastDate})" : '');
            }
        }

        // Rebuild one shared date axis; markets closed at weekends carry the last close forward (as graf does).
        $all = [];
        foreach ($maps as $m) {
            $all += array_flip(array_keys($m));
        }
        $dates = array_keys($all);
        sort($dates);
        $out = ['updated_at' => gmdate('Y-m-d H:i:s'), 'primary' => self::URL, 'dates' => $dates, 'series' => []];
        foreach (self::SERIES as $k => [$name, $unit, , $carry]) {
            $vals = [];
            $last = null;
            $lastDate = '';
            foreach ($dates as $d) {
                if (isset($maps[$k][$d])) {
                    $last = $maps[$k][$d];
                    $lastDate = $d;
                    $vals[] = round($last, 4);
                } else {
                    // Carry over a weekend or holiday only (max 4 days), never present stale data as current.
                    $vals[] = ($carry && $last !== null && strtotime($d) - strtotime($lastDate) <= 4 * 86400) ? round($last, 4) : null;
                }
            }
            $out['series'][$k] = ['name' => $name, 'unit' => $unit, 'source' => $sources[$k], 'last_date' => $lastDate, 'values' => $vals];
        }

        $ok = count($dates) > 1000;
        if ($ok) {
            $dir = dirname(self::file());
            is_dir($dir) || mkdir($dir, 0775, true);
            $tmp = self::file() . '.tmp';
            file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            rename($tmp, self::file());
            self::$data = $out;
        } else {
            $log[] = 'Not saved: too little data (' . count($dates) . ' days) - kept the previous file.';
        }
        Settings::save(['market_last_run' => gmdate('Y-m-d H:i:s'), 'market_log' => implode("\n", $log)]);
        return ['ok' => $ok, 'log' => $log];
    }

    // ------------------------------------------------------------------ sources

    private static function fetchGraf(): array
    {
        $html = self::http(getenv('MARKET_GRAF_URL') ?: self::URL); // env override only for testing the fallbacks
        if (!preg_match('/window\.CHART_DATA\s*=\s*(\{.*?\})\s*;\s*window\.CSV_KEY/s', $html, $m)) {
            throw new \RuntimeException('CHART_DATA not found in the page');
        }
        $d = json_decode($m[1], true);
        $n = count($d['dates'] ?? []);
        if ($n < 1000) {
            throw new \RuntimeException("unexpected data ({$n} dates)");
        }
        $series = [];
        foreach (self::SERIES as $k => $_) {
            if (isset(self::BINANCE_ONLY[$k])) {
                continue;
            }
            $v = $d['series'][$k]['values'] ?? null;
            if (!is_array($v) || count($v) !== $n) {
                throw new \RuntimeException("series {$k} missing or wrong length");
            }
            $series[$k] = $v;
        }
        return ['dates' => $d['dates'], 'series' => $series];
    }

    /**
     * graf.incrementum.si dates a value by the day it was recorded, not the day it closed:
     * BTC, gold and F&G one day later, VIX two trading days later. Fallbacks are shifted the same way so a patched tail joins without a jump.
     */
    private const LAG_DAYS = ['BTC' => 1, 'GOLD' => 1, 'FG' => 1, 'VIX' => 2, 'BTCD' => 0, 'SP500' => 1];

    /** @return array{0: string, 1: array<string, float>} [source label, date => value] for about the last 60 days, in graf's dating */
    private static function fallback(string $key): array
    {
        [$src, $points] = self::fallbackRaw($key);
        $lag = self::LAG_DAYS[$key] ?? 0;
        $out = [];
        foreach ($points as $d => $v) {
            // Markets closed at weekends (VIX, S&P 500) lag in trading days, the rest in calendar days.
            $unit = in_array($key, ['VIX', 'SP500'], true) ? 'weekdays' : 'days';
            $out[$lag ? gmdate('Y-m-d', strtotime("{$d} 12:00 UTC +{$lag} {$unit}")) : $d] = $v;
        }
        ksort($out);
        return [$src, $out];
    }

    private static function fallbackRaw(string $key): array
    {
        switch ($key) {
            case 'BTC':
                return ['Binance (BTCEUR)', self::binance('BTCEUR')];
            case 'GOLD':
                $usd = self::binance('PAXGUSDT');
                $fx = self::ecbUsd();
                $out = [];
                $rate = null;
                ksort($fx);
                foreach ($usd as $d => $v) {
                    foreach ($fx as $fd => $r) {
                        if ($fd <= $d) {
                            $rate = $r;
                        }
                    }
                    if ($rate) {
                        $out[$d] = $v * self::OZ_PER_KG / $rate;
                    }
                }
                return ['Binance PAXG + ECB (EUR/kg)', $out];
            case 'FG':
                $j = json_decode(self::http('https://api.alternative.me/fng/?limit=60&format=json'), true);
                $out = [];
                foreach ($j['data'] ?? [] as $r) {
                    $out[gmdate('Y-m-d', (int) $r['timestamp'])] = (float) $r['value'];
                }
                return ['Alternative.me', $out];
            case 'BTCD':
                $j = json_decode(self::http('https://api.coingecko.com/api/v3/global'), true);
                $v = $j['data']['market_cap_percentage']['btc'] ?? null;
                if ($v === null) {
                    throw new \RuntimeException('no btc dominance in CoinGecko answer');
                }
                return ['CoinGecko', [gmdate('Y-m-d') => (float) $v]];
            case 'VIX':
                $out = [];
                foreach (array_slice(explode("\n", trim(self::http('https://cdn.cboe.com/api/global/us_indices/daily_prices/VIX_History.csv'))), -60) as $line) {
                    $c = str_getcsv($line, ',', '"', '');
                    if (preg_match('#^(\d\d)/(\d\d)/(\d{4})$#', $c[0] ?? '', $m)) {
                        $out["{$m[3]}-{$m[1]}-{$m[2]}"] = (float) $c[4];
                    }
                }
                return ['CBOE', $out];
            case 'SP500':
                $key = trim((string) Settings::get('fred_api_key'));
                if ($key === '') {
                    throw new \RuntimeException('no fallback without a FRED API key (Settings → Integrations)');
                }
                $j = json_decode(self::http('https://api.stlouisfed.org/fred/series/observations?series_id=SP500&file_type=json&sort_order=desc&limit=60&api_key=' . rawurlencode($key)), true);
                $out = [];
                foreach ($j['observations'] ?? [] as $o) {
                    if (is_numeric($o['value'])) {
                        $out[$o['date']] = (float) $o['value'];
                    }
                }
                return ['FRED', $out];
        }
        throw new \RuntimeException('no fallback');
    }

    private static function binance(string $symbol): array
    {
        $rows = json_decode(self::http("https://data-api.binance.vision/api/v3/klines?symbol={$symbol}&interval=1d&limit=60"), true);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[gmdate('Y-m-d', intdiv((int) $r[0], 1000))] = (float) $r[4];
        }
        if (!$out) {
            throw new \RuntimeException("Binance {$symbol}: no data");
        }
        return $out;
    }

    /** Daily closes from $from (Y-m-d) to today, 1000 days per request. @return array<string, float> */
    private static function binanceHistory(string $symbol, string $from): array
    {
        $out = [];
        $start = strtotime("{$from} 00:00 UTC") * 1000;
        for ($page = 0; $page < 10; $page++) {
            $rows = json_decode(self::http("https://data-api.binance.vision/api/v3/klines?symbol={$symbol}&interval=1d&limit=1000&startTime={$start}"), true);
            if (!is_array($rows) || !$rows) {
                break;
            }
            foreach ($rows as $r) {
                $out[gmdate('Y-m-d', intdiv((int) $r[0], 1000))] = (float) $r[4];
            }
            if (count($rows) < 1000) {
                break;
            }
            $start = (int) end($rows)[0] + 86400000;
        }
        if (!$out) {
            throw new \RuntimeException("Binance {$symbol}: no data");
        }
        return $out;
    }

    private static function ecbUsd(): array
    {
        $out = [];
        foreach (explode("\n", self::http('https://data-api.ecb.europa.eu/service/data/EXR/D.USD.EUR.SP00.A?lastNObservations=70&format=csvdata')) as $i => $line) {
            $c = str_getcsv($line, ',', '"', '');
            if ($i > 0 && isset($c[7]) && is_numeric($c[7])) {
                $out[$c[6]] = (float) $c[7];
            }
        }
        return $out;
    }

    private static function http(string $url): string
    {
        // curl: shared hosting often has allow_url_fopen off, so file_get_contents() can not open URLs there
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20, CURLOPT_USERAGENT => self::UA,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ]);
        $body = curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
        $error = curl_error($c);
        if (!is_string($body) || $status !== 200) {
            throw new \RuntimeException(parse_url($url, PHP_URL_HOST) . " HTTP {$status}" . ($error !== '' ? " ({$error})" : ''));
        }
        return $body;
    }

    // ------------------------------------------------------------------ content placeholders

    /** Replace {{market:…}} placeholders in page HTML. Unknown keys render "-" (never break the page). */
    public static function expand(string $html): string
    {
        if (!str_contains($html, '{{market:')) {
            return $html;
        }
        return preg_replace_callback('/\{\{market:(value|date|source|table)(?:\s+([^}]*))?\}\}/', function ($m) {
            $args = preg_split('/\s+/', trim($m[2] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            return match ($m[1]) {
                'value' => self::valueHtml($args[0] ?? '', isset($args[1]) ? (int) $args[1] : null),
                'date' => self::dateHtml($args[0] ?? null),
                'source' => htmlspecialchars((string) (self::load()['series'][$args[0] ?? '']['source'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                'table' => self::tableHtml(explode(',', $args[0] ?? ''), $args[1] ?? '1y', in_array('indeks', $args, true)),
            };
        }, $html);
    }

    /** @return list<?float> full series for KEY or KEY.fnN */
    public static function series(string $expr): ?array
    {
        $d = self::load();
        if (!$d || !preg_match('/^([A-Z0-9]+)(?:\.(sma|ratio|dev|chg)(\d{1,3}))?$/', $expr, $m) || !isset($d['series'][$m[1]])) {
            return null;
        }
        $v = $d['series'][$m[1]]['values'];
        if (empty($m[2])) {
            return $v;
        }
        $n = max(1, (int) $m[3]);
        $out = [];
        $sum = 0.0;
        $cnt = 0;
        $win = [];
        foreach ($v as $i => $x) {
            $win[] = $x;
            if ($x !== null) {
                $sum += $x;
                $cnt++;
            }
            if (count($win) > $n) {
                $old = array_shift($win);
                if ($old !== null) {
                    $sum -= $old;
                    $cnt--;
                }
            }
            $sma = count($win) === $n && $cnt === $n ? $sum / $n : null;
            $out[] = match ($m[2]) {
                'sma' => $sma,
                'ratio' => $sma && $x !== null ? $x / $sma : null,
                'dev' => $sma && $x !== null ? ($x / $sma - 1) * 100 : null,
                'chg' => ($i >= $n && $x !== null && ($p = $v[$i - $n]) ) ? ($x / $p - 1) * 100 : null,
            };
        }
        return $out;
    }

    private static function latest(string $expr): ?array
    {
        $s = self::series($expr);
        if (!$s) {
            return null;
        }
        $dates = self::load()['dates'];
        for ($i = count($s) - 1; $i >= 0; $i--) {
            if ($s[$i] !== null) {
                return [$dates[$i], $s[$i]];
            }
        }
        return null;
    }

    private static function valueHtml(string $expr, ?int $decimals): string
    {
        $l = self::latest($expr);
        if (!$l) {
            return '-';
        }
        [$key, $fn] = array_pad(explode('.', $expr, 2), 2, null);
        $pct = $fn && preg_match('/^(dev|chg)/', $fn);
        $dec = $decimals ?? ($pct ? 1 : ($fn && str_starts_with($fn, 'ratio') ? 2 : (self::SERIES[$key][2] ?? 0)));
        $n = Format::number(abs($l[1]), $dec);
        $sign = $l[1] < 0 ? '–' : ($pct && $l[1] > 0 ? '+' : '');
        return $sign . $n . ($pct ? ' %' : '');
    }

    private static function dateHtml(?string $key): string
    {
        $d = self::load();
        if (!$d) {
            return '-';
        }
        $date = $key ? ($d['series'][$key]['last_date'] ?? '') : end($d['dates']);
        return $date ? date('j. n. Y', strtotime($date)) : '-';
    }

    /** Rows: daily up to 1 year, weekly beyond (plus the last day), so long periods stay light. */
    private static function tableHtml(array $keys, string $period, bool $index): string
    {
        $d = self::load();
        $keys = array_values(array_filter(array_map('trim', $keys)));
        $cols = [];
        foreach ($keys as $k) {
            if ($s = self::series($k)) {
                $base = explode('.', $k)[0];
                $cols[$k] = [$s, (self::SERIES[$base][0] ?? $k) . (str_contains($k, '.') ? ' (' . self::label(substr($k, strlen($base) + 1)) . ')' : '')];
            }
        }
        if (!$d || !$cols) {
            return '<!-- market:table: no data -->';
        }
        $dates = $d['dates'];
        $end = end($dates);
        $from = match ($period) {
            '1m' => '-1 month', '3m' => '-3 months', '6m' => '-6 months', '3y' => '-3 years', '5y' => '-5 years',
            'ytd' => 'first day of january this year', 'all' => null, default => '-1 year',
        };
        $start = $from ? date('Y-m-d', strtotime($from, strtotime($end))) : $dates[0];
        $weekly = !in_array($period, ['1m', '3m', '6m', 'ytd', '1y'], true);
        $idx = array_keys(array_filter($dates, fn($x) => $x >= $start));
        $first = [];
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $h = '<table><thead><tr><th>Datum</th>';
        foreach ($cols as [, $label]) {
            $h .= '<th>' . $e($label) . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        $last = end($idx);
        foreach ($idx as $n => $i) {
            if ($weekly && $n % 7 !== 0 && $i !== $last) {
                continue;
            }
            $h .= '<tr><td>' . $dates[$i] . '</td>';
            foreach ($cols as $k => [$s]) {
                $v = $s[$i];
                if ($index && $v !== null) {
                    $first[$k] ??= $v;
                    $v = $first[$k] ? $v / $first[$k] * 100 : null;
                }
                $h .= '<td>' . ($v === null ? '' : str_replace('.', ',', rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'))) . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }

    private static function label(string $fn): string
    {
        preg_match('/^([a-z]+)(\d+)$/', $fn, $m);
        return match ($m[1] ?? '') {
            'sma' => "{$m[2]}-dnevno povprečje", 'ratio' => "razmerje do {$m[2]}-dnevnega povprečja",
            'dev' => "odmik od {$m[2]}-dnevnega povprečja, %", 'chg' => "sprememba v {$m[2]} dneh, %", default => $fn,
        };
    }
}
