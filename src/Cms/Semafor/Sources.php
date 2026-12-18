<?php
declare(strict_types=1);

namespace App\Cms\Semafor;

/**
 * Raw data for Tržni semafor, from free public sources (no keys). Every source keeps its whole history in
 * storage/semafor/<name>.json; a run fetches again only when the copy is older than its TTL, and incremental sources
 * fetch only the last days. When a source fails, the last good copy is used and the error is collected in $errors,
 * so one broken source never stops the others.
 *
 * Each method returns a series: [Y-m-d (or Y-m) => float], oldest first.
 */
final class Sources
{
    private const UA = 'IncrementumSite/1.0 (+https://inc.si)';
    /** Yahoo answers 429 to unknown clients; it serves a normal browser user agent. */
    private const BROWSER_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    private const TTL = 6 * 3600;

    /** @var array<string, string> source => last error */
    public array $errors = [];
    /** @var array<string, array> */
    private array $mem = [];

    public function __construct(private bool $offline = false)
    {
    }

    public static function dir(): string
    {
        return BASE_PATH . '/storage/semafor';
    }

    // ------------------------------------------------------------------ cache

    /** @return array{at: int, data: array} */
    private function read(string $name): array
    {
        $f = self::dir() . "/{$name}.json";
        $j = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($j) && isset($j['data']) ? $j : ['at' => 0, 'data' => []];
    }

    private function write(string $name, array $data): void
    {
        is_dir(self::dir()) || mkdir(self::dir(), 0775, true);
        $f = self::dir() . "/{$name}.json";
        file_put_contents("{$f}.tmp", json_encode(['at' => time(), 'data' => $data], JSON_UNESCAPED_SLASHES));
        rename("{$f}.tmp", $f);
    }

    /**
     * Cached series. $fetch(array $old): array returns the new full data (it may extend $old). Fetch errors keep $old.
     */
    private function cached(string $name, callable $fetch, int $ttl = self::TTL): array
    {
        if (isset($this->mem[$name])) {
            return $this->mem[$name];
        }
        $c = $this->read($name);
        if (!$this->offline && time() - (int) $c['at'] > $ttl) {
            try {
                $new = $fetch($c['data']);
                if (!$new) {
                    throw new \RuntimeException('no data');
                }
                ksort($new);
                $this->write($name, $new);
                $c['data'] = $new;
            } catch (\Throwable $e) {
                $this->errors[$name] = $e->getMessage();
            }
        }
        return $this->mem[$name] = $c['data'];
    }

    public static function http(string $url, bool $browser = false, int $timeout = 40): string
    {
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $timeout, CURLOPT_USERAGENT => $browser ? self::BROWSER_UA : self::UA,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_ENCODING => '',
        ]);
        $body = curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
        $error = curl_error($c);
        if (!is_string($body) || $status !== 200) {
            throw new \RuntimeException(parse_url($url, PHP_URL_HOST) . " HTTP {$status}" . ($error !== '' ? " ({$error})" : ''));
        }
        return $body;
    }

    private static function json(string $url, bool $browser = false): array
    {
        $j = json_decode(self::http($url, $browser), true);
        if (!is_array($j)) {
            throw new \RuntimeException(parse_url($url, PHP_URL_HOST) . ': not JSON');
        }
        return $j;
    }

    private static function day(int|float $unix): string
    {
        return gmdate('Y-m-d', (int) $unix);
    }

    // ------------------------------------------------------------------ USA (FRED, Shiller)

    /** FRED series as published (fredgraph CSV, no key). Monthly/quarterly series are dated the first day of the period. */
    public function fred(string $id): array
    {
        return $this->cached('fred-' . strtolower($id), function () use ($id) {
            $out = [];
            foreach (explode("\n", self::http('https://fred.stlouisfed.org/graph/fredgraph.csv?id=' . rawurlencode($id), false, 60)) as $line) {
                $p = str_getcsv(trim($line), ',', '"', '');
                if (count($p) === 2 && preg_match('/^\d{4}-\d\d-\d\d$/', $p[0]) && is_numeric($p[1])) {
                    $out[$p[0]] = (float) $p[1];
                }
            }
            return $out;
        }, 12 * 3600);
    }

    /** Robert Shiller's monthly S&P data (datasets/s-and-p-500): [Y-m-d => [PE10|null, earnings|null, CPI]]. */
    public function shiller(): array
    {
        return $this->cached('shiller', function () {
            $rows = explode("\n", self::http('https://raw.githubusercontent.com/datasets/s-and-p-500/main/data/data.csv'));
            $head = str_getcsv(array_shift($rows), ',', '"', '');
            $ix = array_flip($head);
            $out = [];
            foreach ($rows as $line) {
                $p = str_getcsv(trim($line), ',', '"', '');
                if (count($p) < count($head) || !preg_match('/^\d{4}-\d\d-\d\d$/', $p[0])) {
                    continue;
                }
                $num = fn($k) => isset($ix[$k]) && is_numeric($p[$ix[$k]]) ? (float) $p[$ix[$k]] : null;
                $out[$p[0]] = [$num('PE10'), $num('Earnings'), $num('Consumer Price Index')];
            }
            return $out;
        }, 24 * 3600);
    }

    // ------------------------------------------------------------------ crypto

    /** Coin Metrics Community API: [Y-m-d => [price USD, MVRV, market cap USD]]. Incremental. */
    public function coinmetrics(): array
    {
        return $this->cached('coinmetrics', function (array $old) {
            $from = $old ? date('Y-m-d', strtotime(array_key_last($old) . ' -5 days')) : '2010-01-01';
            $url = 'https://community-api.coinmetrics.io/v4/timeseries/asset-metrics?assets=btc&metrics=PriceUSD,CapMVRVCur,CapMrktCurUSD'
                . '&frequency=1d&page_size=10000&start_time=' . $from;
            for ($i = 0; $url && $i < 5; $i++) {
                $j = self::json($url);
                foreach ($j['data'] ?? [] as $r) {
                    if (isset($r['PriceUSD'], $r['CapMVRVCur'], $r['CapMrktCurUSD'])) {
                        $old[substr($r['time'], 0, 10)] = [(float) $r['PriceUSD'], (float) $r['CapMVRVCur'], (float) $r['CapMrktCurUSD']];
                    }
                }
                $url = $j['next_page_url'] ?? null;
            }
            return $old;
        });
    }

    /** Crypto Fear & Greed (alternative.me), daily since 2018. */
    public function fearGreed(): array
    {
        return $this->cached('feargreed', function () {
            $out = [];
            foreach (self::json('https://api.alternative.me/fng/?limit=0&format=json')['data'] ?? [] as $r) {
                $out[self::day((int) $r['timestamp'])] = (float) $r['value'];
            }
            return $out;
        });
    }

    /** USD stablecoins in circulation (DefiLlama), USD. */
    public function stablecoins(): array
    {
        return $this->cached('stablecoins', function () {
            $out = [];
            foreach (self::json('https://stablecoins.llama.fi/stablecoincharts/all') as $r) {
                $v = $r['totalCirculatingUSD']['peggedUSD'] ?? null;
                if ($v) {
                    $out[self::day((int) $r['date'])] = (float) $v;
                }
            }
            return $out;
        }, 12 * 3600);
    }

    /** Binance BTCUSDT perpetual funding: [Y-m-d => average 8-hour rate that day]. Incremental (stores the raw rates). */
    public function funding(): array
    {
        $raw = $this->cached('funding-raw', function (array $old) {
            $start = $old ? ((int) array_key_last($old) + 1) : 1568102400000; // 2019-09-10
            for ($i = 0; $i < 20; $i++) {
                $rows = self::json("https://fapi.binance.com/fapi/v1/fundingRate?symbol=BTCUSDT&limit=1000&startTime={$start}");
                foreach ($rows as $r) {
                    $old[(string) $r['fundingTime']] = (float) $r['fundingRate'];
                }
                if (count($rows) < 1000) {
                    break;
                }
                $start = (int) end($rows)['fundingTime'] + 1;
            }
            return $old;
        });
        $days = [];
        foreach ($raw as $ms => $rate) {
            $days[self::day((int) $ms / 1000)][] = $rate;
        }
        return array_map(fn($r) => array_sum($r) / count($r), $days);
    }

    /** Daily close BTC-USD on Coinbase and BTCUSDT on Binance: [Y-m-d => [coinbase, binance]]. Incremental. */
    public function exchanges(): array
    {
        return $this->cached('exchanges', function (array $old) {
            $from = $old ? strtotime(array_key_last($old) . ' -3 days') : strtotime('2019-01-01');
            $cb = [];
            for ($t = $from; $t < time(); $t += 300 * 86400) {
                $url = 'https://api.exchange.coinbase.com/products/BTC-USD/candles?granularity=86400&start=' . gmdate('Y-m-d\TH:i:s\Z', $t)
                    . '&end=' . gmdate('Y-m-d\TH:i:s\Z', min(time(), $t + 299 * 86400));
                foreach (self::json($url) as $r) {
                    $cb[self::day($r[0])] = (float) $r[4];
                }
            }
            $bn = [];
            for ($t = $from * 1000, $i = 0; $i < 10; $i++) {
                $rows = self::json("https://data-api.binance.vision/api/v3/klines?symbol=BTCUSDT&interval=1d&limit=1000&startTime={$t}");
                foreach ($rows as $r) {
                    $bn[self::day($r[0] / 1000)] = (float) $r[4];
                }
                if (count($rows) < 1000) {
                    break;
                }
                $t = (int) end($rows)[0] + 86400000;
            }
            foreach ($cb as $d => $c) {
                if (isset($bn[$d])) {
                    $old[$d] = [$c, $bn[$d]];
                }
            }
            unset($old[gmdate('Y-m-d')]); // today's candle is not closed yet
            return $old;
        });
    }

    /** US spot bitcoin ETF net flows (Farside), million USD per trading day, since 11. 1. 2024. */
    public function etfFlows(): array
    {
        return $this->cached('etf-flows', function () {
            $html = self::http('https://farside.co.uk/bitcoin-etf-flow-all-data/', true, 60);
            $p = strpos($html, '<table class="etf"');
            if ($p === false) {
                throw new \RuntimeException('farside: table not found');
            }
            $t = substr($html, $p, (int) strpos($html, '</table>', $p) - $p);
            $out = [];
            preg_match_all('#<tr[^>]*>(.*?)</tr>#s', $t, $rows);
            foreach ($rows[1] as $r) {
                preg_match_all('#<t[dh][^>]*>(.*?)</t[dh]>#s', $r, $c);
                $cells = array_map(fn($x) => trim(html_entity_decode(strip_tags($x))), $c[1]);
                $d = \DateTimeImmutable::createFromFormat('!d M Y', $cells[0] ?? '');
                $v = str_replace(',', '', (string) end($cells));
                if (!$d || $v === '' || $v === '-') {
                    continue;
                }
                $out[$d->format('Y-m-d')] = preg_match('/^\((.+)\)$/', $v, $m) ? -(float) $m[1] : (float) $v;
            }
            unset($out[gmdate('Y-m-d')]); // filled in during the day
            return $out;
        }, 12 * 3600);
    }

    // ------------------------------------------------------------------ gold, silver

    /** Front-month COMEX futures daily close (Yahoo) since 2000: GC=F gold, SI=F silver, USD/oz. */
    public function metal(string $symbol): array
    {
        return $this->cached('metal-' . strtolower($symbol), function (array $old) use ($symbol) {
            $from = $old ? strtotime(array_key_last($old) . ' -10 days') : 946684800;
            $j = self::json("https://query2.finance.yahoo.com/v8/finance/chart/{$symbol}=F?period1={$from}&period2=" . time() . '&interval=1d', true);
            $r = $j['chart']['result'][0] ?? null;
            if (!$r) {
                throw new \RuntimeException('yahoo: no result');
            }
            foreach ($r['timestamp'] ?? [] as $i => $t) {
                $c = $r['indicators']['quote'][0]['close'][$i] ?? null;
                if ($c) {
                    $old[self::day($t)] = (float) $c;
                }
            }
            return $old;
        });
    }

    /** World Bank monthly averages since 1960 (static file) + months after it from the daily closes: [Y-m => [gold, silver]]. */
    public function metalsMonthly(): array
    {
        if (isset($this->mem['metals-monthly'])) {
            return $this->mem['metals-monthly'];
        }
        $out = json_decode((string) file_get_contents(BASE_PATH . '/resources/data/gold-silver-monthly.json'), true)['months'] ?? [];
        $last = array_key_last($out);
        $g = $s = [];
        foreach ($this->metal('GC') as $d => $v) {
            $g[substr($d, 0, 7)][] = $v;
        }
        foreach ($this->metal('SI') as $d => $v) {
            $s[substr($d, 0, 7)][] = $v;
        }
        foreach ($g as $m => $vals) {
            if ($m > $last && isset($s[$m])) {
                $out[$m] = [array_sum($vals) / count($vals), array_sum($s[$m]) / count($s[$m])];
            }
        }
        ksort($out);
        return $this->mem['metals-monthly'] = $out;
    }

    // ------------------------------------------------------------------ Slovenia, euro area

    /** SBITOP daily close (Ljubljana Stock Exchange, ISIN SI0026109882); the API serves 2018 onwards. */
    public function sbitop(): array
    {
        return $this->cached('sbitop', function () {
            $j = self::json('https://rest.ljse.si/web/Bvt9fe2peQ7pwpyYqODM/index-history/XLJU/SI0026109882/2018-01-01/' . gmdate('Y-m-d') . '/json');
            $out = [];
            foreach ($j['history'] ?? [] as $r) {
                if (is_numeric($r['last_value'] ?? null)) {
                    $out[substr((string) $r['date'], 0, 10)] = (float) $r['last_value'];
                }
            }
            return $out;
        });
    }

    /** Slovenia nominal GDP per quarter (Eurostat namq_10_gdp, million EUR): [YYYY-Qn => value]. */
    public function gdpSi(): array
    {
        return $this->cached('gdp-si', function () {
            $j = self::json('https://ec.europa.eu/eurostat/api/dissemination/statistics/1.0/data/namq_10_gdp?geo=SI&unit=CP_MEUR&s_adj=NSA&na_item=B1GQ&format=JSON');
            $periods = array_flip($j['dimension']['time']['category']['index'] ?? []);
            $out = [];
            foreach ($j['value'] ?? [] as $i => $v) {
                if (isset($periods[(int) $i])) {
                    $out[$periods[(int) $i]] = (float) $v;
                }
            }
            return $out;
        }, 24 * 3600);
    }

    /** ECB data API series (CSV): [period => value], period as the ECB gives it (2026-10). */
    public function ecb(string $flow, string $key): array
    {
        return $this->cached('ecb-' . strtolower($flow . '-' . preg_replace('/[^A-Za-z0-9]+/', '-', $key)), function () use ($flow, $key) {
            $rows = explode("\n", self::http("https://data-api.ecb.europa.eu/service/data/{$flow}/{$key}?format=csvdata&startPeriod=2000-01", false, 90));
            $head = array_flip(str_getcsv(array_shift($rows), ',', '"', ''));
            $out = [];
            foreach ($rows as $line) {
                $p = str_getcsv(trim($line), ',', '"', '');
                if (isset($p[$head['OBS_VALUE']]) && is_numeric($p[$head['OBS_VALUE']])) {
                    $out[$p[$head['TIME_PERIOD']]] = (float) $p[$head['OBS_VALUE']];
                }
            }
            return $out;
        }, 24 * 3600);
    }
}
