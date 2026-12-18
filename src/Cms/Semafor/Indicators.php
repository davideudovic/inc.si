<?php
declare(strict_types=1);

namespace App\Cms\Semafor;

use App\Cms\Datasets;
use App\Core\Format;

/**
 * Tržni semafor: the 23 indicators and 4 market temperatures, computed from Sources for any day ($asOf).
 * The method was matched against the page published on 30. 11. 2026 (values, previous values, notes and temperatures).
 *
 * Every indicator gives: value, data date, date label, context note, zone (by the "Razvrstitev" rules on the page) and
 * a score 0-100 for the temperature: the share of the indicator's own history below today's value (window as the note
 * says), turned round where the rules treat LOW values as the warning (VIX, high-yield spread, yield curve, SI spread).
 */
final class Indicators
{
    /** market => [dataset key, groups of indicator keys averaged as one] */
    public const MARKETS = [
        'temp-us' => [['cape'], ['buffett', 'tobin'], ['yieldCurve'], ['sp500M2'], ['vix'], ['highYield']],
        'temp-crypto' => [['nupl', 'mvrvZ', 'ssr'], ['mayer'], ['coinbasePremium'], ['fearGreed'], ['fundingRate'], ['etfFlows']],
        'temp-gold' => [['goldReal'], ['goldM2'], ['goldSilver'], ['goldTrend']],
        'temp-si' => [['sbitopM2', 'sbitopGdp'], ['sbitopTrend'], ['siSpread']],
    ];

    /** Label under a temperature gauge: lower bound => text (colours: green < 45, amber 45-74, red 75+). */
    public const TEMPERATURE_LABELS = [0 => 'Skrajni strah', 25 => 'Strah', 45 => 'Previdnost', 55 => 'Izrazit optimizem', 75 => 'Evforija'];

    private const MONTHS = ['januar', 'februar', 'marec', 'april', 'maj', 'junij', 'julij', 'avgust', 'september', 'oktober', 'november', 'december'];

    /** @var array<string, mixed> built series, shared by every $asOf */
    private array $memo = [];

    public function __construct(private Sources $src)
    {
    }

    /** Every indicator for $asOf: key => result, or key => ['error' => message]. */
    public function all(string $asOf): array
    {
        $out = [];
        foreach (array_merge(...array_merge(...array_values(self::MARKETS))) as $key) {
            try {
                $out[$key] = $this->{$key}($asOf);
            } catch (\Throwable $e) {
                $out[$key] = ['error' => $e->getMessage()];
            }
        }
        return $out;
    }

    /** Temperatures from all() results: market key => [value, label] or null when an indicator is missing. */
    public static function temperatures(array $results): array
    {
        $out = [];
        foreach (self::MARKETS as $market => $groups) {
            $scores = [];
            foreach ($groups as $group) {
                $g = array_map(fn($k) => $results[$k]['score'] ?? null, $group);
                if (in_array(null, $g, true)) {
                    $out[$market] = null;
                    continue 2;
                }
                $scores[] = TS::mean($g);
            }
            $out[$market] = round(TS::mean($scores));
        }
        return $out;
    }

    public static function temperatureLabel(float $v): string
    {
        $label = '';
        foreach (self::TEMPERATURE_LABELS as $from => $text) {
            if ($v >= $from) {
                $label = $text;
            }
        }
        return $label;
    }

    // ------------------------------------------------------------------ helpers

    private function ts(string $name, callable $build): TS
    {
        return $this->memo[$name] ??= new TS($build());
    }

    private function at(TS $s, string $asOf, string $what): array
    {
        return $s->asof($asOf) ?? throw new \RuntimeException("{$what}: no data before {$asOf}");
    }

    private static function n(float $v, int $dec, bool $signed = false): string
    {
        return ($v < 0 ? '–' : ($signed && $v > 0 ? '+' : '')) . Format::number(abs($v), $dec);
    }

    private static function pct(float $v): string
    {
        return (string) (int) round($v);
    }

    private static function date(string $d): string
    {
        return Datasets::longDate($d);
    }

    private static function month(string $ym): string
    {
        return self::MONTHS[(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4);
    }

    private static function monthEnd(string $ym): string
    {
        return date('Y-m-t', strtotime(substr($ym, 0, 7) . '-01'));
    }

    /** Zone from thresholds: red at or above $red, amber at or above $amber. */
    private static function up(float $v, float $red, float $amber): string
    {
        return $v >= $red ? 'red' : ($v >= $amber ? 'amber' : 'green');
    }

    /** Zone from the share of history below the value: top 10 % red, top 30 % amber. */
    private static function topShare(float $below): string
    {
        return $below >= 90 ? 'red' : ($below >= 70 ? 'amber' : 'green');
    }

    private static function yearsBack(string $d, int $years): string
    {
        return date('Y-m-d', strtotime("{$d} -{$years} years"));
    }

    private static function r(float $value, string $date, string $label, string $note, string $zone, float $score): array
    {
        return ['value' => $value, 'date' => $date, 'label' => $label, 'note' => $note, 'zone' => $zone, 'score' => $score];
    }

    private static function dayLabel(string $d): string
    {
        return 'Datum podatka: ' . self::date($d);
    }

    // ------------------------------------------------------------------ USA

    private function cape(string $asOf): array
    {
        $sp = $this->ts('sp500', fn() => $this->src->fred('SP500'));
        $cpi = $this->ts('cpi', fn() => $this->src->fred('CPIAUCSL'));
        [$d, $p] = $this->at($sp, $asOf, 'S&P 500');
        $cpiNow = $this->at($cpi, $d, 'CPI')[1];
        $earn = [];
        foreach ($this->src->shiller() as $m => [, $e, $c]) {
            if ($e !== null && $c && $m <= $d) {
                $earn[] = $e * $cpiNow / $c;
            }
        }
        if (count($earn) < 120) {
            throw new \RuntimeException('Shiller earnings: too few months');
        }
        $value = $p / TS::mean(array_slice($earn, -120));
        $hist = $this->ts('pe10', fn() => array_filter(array_map(fn($r) => $r[0], $this->src->shiller()), fn($v) => $v !== null))->window(null, $d);
        return self::r($value, $d, self::dayLabel($d), 'Dolgoročno povprečje od leta 1871: ' . self::n(TS::mean($hist), 1) . ' ×',
            self::up($value, 30, 20), TS::below($hist, $value));
    }

    /** Market value of US non-financial corporate equities (NCBEILQ027S) per quarter. */
    private function quarterly(string $over, float $scale): array
    {
        $mv = $this->src->fred('NCBEILQ027S');
        $den = $this->src->fred($over);
        $out = [];
        foreach ($mv as $q => $v) {
            if (!empty($den[$q])) {
                $out[$q] = $v / $scale / $den[$q];
            }
        }
        return $out;
    }

    private static function quarterLabel(string $q): array
    {
        $n = intdiv((int) substr($q, 5, 2) - 1, 3) + 1;
        return ["Obdobje podatkov: {$n}. četrtletje " . substr($q, 0, 4), date('Y-m-t', strtotime(substr($q, 0, 4) . '-' . ($n * 3) . '-01'))];
    }

    private function buffett(string $asOf): array
    {
        $ratio = $this->ts('buffett', fn() => array_map(fn($v) => $v * 100, $this->quarterly('GDP', 1000)));
        $i = $ratio->index($asOf);
        if ($i < 8) {
            throw new \RuntimeException('Buffett: no data');
        }
        // Log-linear trend since 1947 (the ratio grows about 1.8 % a year); the zone uses the deviation from it.
        $xs = $ys = [];
        for ($j = 0; $j <= $i; $j++) {
            $xs[] = (strtotime($ratio->keys[$j]) - strtotime('1947-01-01')) / (365.25 * 86400);
            $ys[] = log($ratio->vals[$j]);
        }
        $mx = TS::mean($xs);
        $my = TS::mean($ys);
        $num = $den = 0.0;
        foreach ($xs as $j => $x) {
            $num += ($x - $mx) * ($ys[$j] - $my);
            $den += ($x - $mx) ** 2;
        }
        $b = $num / $den;
        $a = $my - $b * $mx;
        $devs = [];
        foreach ($xs as $j => $x) {
            $devs[] = ($ratio->vals[$j] / exp($a + $b * $x) - 1) * 100;
        }
        $dev = end($devs);
        $trend = exp($a + $b * end($xs));
        [$label, $date] = self::quarterLabel($ratio->keys[$i]);
        return self::r($ratio->vals[$i], $date, $label, self::n($dev, 0, true) . ' % glede na dolgoletni trend (' . self::n($trend, 0) . ' % BDP)',
            self::up($dev, 40, 10), TS::below($devs, $dev));
    }

    private function tobin(string $asOf): array
    {
        $q = $this->ts('tobin', fn() => $this->quarterly('TNWMVBSNNCB', 1));
        [$k, $v] = $this->at($q, $asOf, 'Tobin Q');
        $hist = $q->window(null, $k);
        [$label, $date] = self::quarterLabel($k);
        return self::r($v, $date, $label, 'Povprečje od leta 1945: ' . self::n(TS::mean($hist), 2), self::up($v, 1.4, 1.0), TS::below($hist, $v));
    }

    private function yieldCurve(string $asOf): array
    {
        $s = $this->ts('t10y2y', fn() => $this->src->fred('T10Y2Y'));
        [$d, $v] = $this->at($s, $asOf, 'T10Y2Y');
        $i = $s->index($d);
        $lastNeg = null;
        for ($j = $i; $j >= 0; $j--) {
            if ($s->vals[$j] < 0) {
                $lastNeg = $s->keys[$j];
                break;
            }
        }
        $months = $lastNeg ? (int) round((strtotime($d) - strtotime($lastNeg)) / (30.4375 * 86400)) : null;
        $zone = $v < 0 ? 'red' : (($v < 0.5 || ($months !== null && $months <= 24)) ? 'amber' : 'green');
        $note = $v < 0 ? 'Razlika je negativna.' : ($lastNeg ? 'Razlika je bila nazadnje negativna ' . self::date($lastNeg) . ' (pred ' . $months . ' '
            . ($months === 1 ? 'mesecem' : ($months === 2 ? 'mesecema' : 'meseci')) . ').' : '');
        return self::r($v, $d, self::dayLabel($d), $note, $zone, 100 - TS::below($s->window(null, $d), $v));
    }

    private function sp500M2(string $asOf): array
    {
        $m2 = $this->ts('m2us', fn() => $this->src->fred('M2SL'));
        $s = $this->ts('sp500m2', function () use ($m2) {
            $out = [];
            foreach ($this->src->fred('SP500') as $d => $p) {
                if ($m = $m2->asof($d)) {
                    $out[$d] = $p / $m[1];
                }
            }
            return $out;
        });
        [$d, $v] = $this->at($s, $asOf, 'S&P 500 / M2');
        $below = TS::below($s->window(self::yearsBack($d, 10), $d), $v);
        return self::r($v, $d, 'Indeks: ' . self::date($d) . '; M2: ' . self::month($m2->asof($d)[0]),
            'Razmerje je višje kot pri ' . self::pct($below) . ' % meritev v zadnjih desetih letih.', self::topShare($below), $below);
    }

    private function vix(string $asOf): array
    {
        $s = $this->ts('vix', fn() => $this->src->fred('VIXCLS'));
        [$d, $v] = $this->at($s, $asOf, 'VIX');
        $hist = $s->window(null, $d);
        return self::r($v, $d, self::dayLabel($d), 'Povprečna vrednost od leta 1990: ' . self::n(TS::mean($hist), 1),
            $v < 13 ? 'red' : ($v < 20 ? 'amber' : 'green'), 100 - TS::below($hist, $v));
    }

    private function highYield(string $asOf): array
    {
        $s = $this->ts('hy', fn() => $this->src->fred('BAMLH0A0HYM2'));
        [$d, $v] = $this->at($s, $asOf, 'High yield');
        $hist = $s->window(null, $d); // FRED publishes the last three years only
        return self::r($v, $d, self::dayLabel($d), 'Mediana od ' . self::date((string) $s->first()) . ': ' . self::n(TS::median($hist), 2) . ' %',
            $v < 3.0 ? 'red' : ($v < 4.5 ? 'amber' : 'green'), 100 - TS::below($hist, $v));
    }

    // ------------------------------------------------------------------ crypto

    private function cm(int $field): array
    {
        return array_map(fn($r) => $r[$field], $this->src->coinmetrics());
    }

    private function nupl(string $asOf): array
    {
        $s = $this->ts('nupl', fn() => array_map(fn($m) => 1 - 1 / $m, $this->cm(1)));
        [$d, $v] = $this->at($s, $asOf, 'NUPL');
        $phase = match (true) {
            $v < 0 => 'kapitulacija', $v < 0.25 => 'upanje in strah', $v < 0.5 => 'optimizem in tesnoba',
            $v < 0.75 => 'prepričanje in zanikanje', default => 'evforija in pohlep',
        };
        return self::r($v, $d, self::dayLabel($d), 'Območje: ' . $phase, self::up($v, 0.6, 0.45), TS::below($s->window(null, $d), $v));
    }

    private function mvrvZ(string $asOf): array
    {
        $s = $this->ts('mvrvz', function () {
            // (market cap - realized cap) / standard deviation of all market caps so far; realized cap = market cap / MVRV.
            $out = [];
            $sum = $sq = 0.0;
            $n = 0;
            foreach ($this->src->coinmetrics() as $d => [, $mvrv, $cap]) {
                $sum += $cap;
                $sq += $cap * $cap;
                $n++;
                $sd = sqrt(max(0, $sq / $n - ($sum / $n) ** 2));
                if ($sd > 0 && $mvrv > 0) {
                    $out[$d] = ($cap - $cap / $mvrv) / $sd;
                }
            }
            return $out;
        });
        [$d, $v] = $this->at($s, $asOf, 'MVRV Z');
        return self::r($v, $d, self::dayLabel($d), 'Vrhovi ciklov po tem izračunu: 10,7 (2013), 10,1 (2017), 7,2 (2021) in 3,4 (2024)',
            self::up($v, 3, 2), TS::below($s->window(null, $d), $v));
    }

    private function ssr(string $asOf): array
    {
        $s = $this->ts('ssr', function () {
            $caps = $this->cm(2);
            $out = [];
            foreach ($this->src->stablecoins() as $d => $st) {
                if (isset($caps[$d]) && $st > 0) {
                    $out[$d] = $caps[$d] / $st;
                }
            }
            return $out;
        });
        [$d, $v] = $this->at($s, $asOf, 'SSR');
        $below = TS::below($s->window(self::yearsBack($d, 4), $d), $v);
        return self::r($v, $d, self::dayLabel($d), 'Razmerje je višje kot pri ' . self::pct($below) . ' % meritev v zadnjih štirih letih.',
            self::topShare($below), $below);
    }

    private function mayer(string $asOf): array
    {
        $s = $this->ts('mayer', fn() => array_map(fn($x) => $x / 100 + 1, TS::devFromMean($this->cm(0), 200)));
        [$d, $v] = $this->at($s, $asOf, 'Mayer');
        $hist = $s->window('2010-12-31', $d);
        return self::r($v, $d, self::dayLabel($d), 'Mediana od leta 2011: ' . self::n(TS::median($hist), 2) . ' ×', self::up($v, 1.8, 1.3), TS::below($hist, $v));
    }

    private function coinbasePremium(string $asOf): array
    {
        $daily = $this->ts('premium', fn() => array_map(fn($r) => ($r[0] / $r[1] - 1) * 100, $this->src->exchanges()));
        $s = $this->ts('premium30', fn() => TS::rolling(array_combine($daily->keys, $daily->vals), 30));
        [$d, $v] = $this->at($s, $asOf, 'Coinbase premium');
        return self::r($v, $d, self::dayLabel($d), 'Povprečje zadnjih 30 dni · zadnja dnevna vrednost: ' . self::n($daily->asof($d)[1], 2, true) . ' %',
            self::up($v, 0.15, 0.05), TS::below($s->window(null, $d), $v));
    }

    private function fearGreed(string $asOf): array
    {
        $s = $this->ts('fng', fn() => $this->src->fearGreed());
        [$d, $v] = $this->at($s, $asOf, 'Fear & Greed');
        $avg = TS::mean($s->window(date('Y-m-d', strtotime("{$d} -30 days")), $d));
        return self::r($v, $d, self::dayLabel($d), 'Povprečje zadnjih 30 dni: ' . self::n($avg, 0), self::up($v, 75, 55), TS::below($s->window(null, $d), $v));
    }

    private function fundingRate(string $asOf): array
    {
        $daily = $this->ts('funding', fn() => array_map(fn($r) => $r * 3 * 365 * 100, $this->src->funding()));
        $s = $this->ts('funding30', fn() => TS::rolling(array_combine($daily->keys, $daily->vals), 30));
        $asOf = min($asOf, date('Y-m-d', strtotime('-1 day'))); // today's rates are not complete
        [$d, $v] = $this->at($s, $asOf, 'Funding');
        return self::r($v, $d, self::dayLabel($d), 'Povprečje zadnjih 30 dni · zadnja dnevna vrednost: ' . self::n($daily->asof($d)[1], 1, true) . ' % letno',
            self::up($v, 20, 10), TS::below($s->window(null, $d), $v));
    }

    private function etfFlows(string $asOf): array
    {
        $flows = $this->src->etfFlows();
        $s = $this->ts('etf30', fn() => array_map(fn($x) => $x / 1000, TS::rolling($flows, 30, true)));
        [$d, $v] = $this->at($s, $asOf, 'ETF flows');
        $total = array_sum(array_filter($flows, fn($k) => $k <= $d, ARRAY_FILTER_USE_KEY)) / 1000;
        return self::r($v, $d, self::dayLabel($d), 'Seštevek zadnjih 30 dni · od ' . self::date((string) array_key_first($flows)) . ' skupaj ' . self::n($total, 1, true) . ' mrd USD',
            self::up($v, 6, 3), TS::below($s->window(null, $d), $v));
    }

    // ------------------------------------------------------------------ gold

    /** Monthly history since 1968 for months before $asOf's month: [Y-m => [gold, silver]]. */
    private function months(string $asOf, string $since = '1968-01'): array
    {
        $cur = substr($asOf, 0, 7);
        return array_filter($this->src->metalsMonthly(), fn($m) => $m >= $since && $m < $cur, ARRAY_FILTER_USE_KEY);
    }

    private function gold(string $asOf): array
    {
        return $this->at($this->ts('gold', fn() => $this->src->metal('GC')), $asOf, 'Gold');
    }

    private function goldReal(string $asOf): array
    {
        [$d, $g] = $this->gold($asOf);
        $cpi = $this->ts('cpi', fn() => $this->src->fred('CPIAUCSL'));
        [$cpiMonth, $cpiNow] = $this->at($cpi, $d, 'CPI');
        $hist = [];
        foreach ($this->months($d) as $m => [$mg]) {
            if ($c = $cpi->asof("{$m}-01")) {
                $hist[] = $mg * $cpiNow / $c[1];
            }
        }
        $below = TS::below($hist, $g);
        return self::r($g, $d, 'Cena: ' . self::date($d) . '; CPI: ' . self::month($cpiMonth),
            'Cena je višja kot pri ' . self::pct($below) . ' % meritev od leta 1968, tudi po upoštevanju inflacije.', self::topShare($below), $below);
    }

    private function goldM2(string $asOf): array
    {
        [$d, $g] = $this->gold($asOf);
        $m2 = $this->ts('m2us', fn() => $this->src->fred('M2SL'));
        [$m2Month, $m2Now] = $this->at($m2, $d, 'M2');
        $v = $g / $m2Now;
        $hist = [];
        foreach ($this->months($d) as $m => [$mg]) {
            if ($x = $m2->asof("{$m}-01")) {
                $hist[] = $mg / $x[1];
            }
        }
        $below = TS::below($hist, $v);
        return self::r($v, $d, 'Cena: ' . self::date($d) . '; M2: ' . self::month($m2Month),
            'Razmerje je višje kot pri ' . self::pct($below) . ' % meritev od leta 1968.', self::topShare($below), $below);
    }

    private function goldSilver(string $asOf): array
    {
        $silver = $this->ts('silver', fn() => $this->src->metal('SI'));
        [$d, $g] = $this->gold($asOf);
        [$ds, $s] = $this->at($silver, $d, 'Silver');
        if ($ds !== $d) {
            [$d, $g] = $this->gold($ds); // same day for both metals
        }
        $v = $g / $s;
        $hist = array_values(array_map(fn($r) => $r[0] / $r[1], $this->months($d)));
        return self::r($v, $d, self::dayLabel($d), 'Mediana od leta 1968: ' . self::n(TS::median($hist), 1), self::up($v, 85, 70), TS::below($hist, $v));
    }

    private function goldTrend(string $asOf): array
    {
        $s = $this->ts('golddev', fn() => TS::devFromMean($this->src->metal('GC'), 200));
        [$d, $v] = $this->at($s, $asOf, 'Gold 200-day');
        // History: each month against the mean of the last 10 months (about 200 trading days), since 1969.
        $dev = TS::devFromMean(array_map(fn($r) => $r[0], $this->months($d, '1968-01')), 10);
        $hist = array_values(array_filter($dev, fn($m) => $m >= '1969-01', ARRAY_FILTER_USE_KEY));
        $below = TS::below($hist, $v);
        return self::r($v, $d, self::dayLabel($d), 'Odmik je višji kot pri ' . self::pct($below) . ' % meritev od leta 1969.', self::up($v, 15, 5), $below);
    }

    // ------------------------------------------------------------------ Slovenia

    private function sbitop(): TS
    {
        return $this->ts('sbitop', fn() => $this->src->sbitop());
    }

    private function sbitopM2(string $asOf): array
    {
        $m2 = $this->ts('m2ea', fn() => $this->src->ecb('BSI', 'M.U2.Y.V.M20.X.1.U2.2300.Z01.E'));
        $s = $this->ts('sbitopm2', function () use ($m2) {
            $out = [];
            foreach ($this->src->sbitop() as $d => $v) {
                if ($m = $m2->asof(substr($d, 0, 7))) {
                    $out[$d] = $v / ($m[1] / 1e6);
                }
            }
            return $out;
        });
        [$d, $v] = $this->at($s, $asOf, 'SBITOP / M2');
        $below = TS::below($s->window(self::yearsBack($d, 10), $d), $v);
        return self::r($v, $d, 'Indeks: ' . self::date($d) . '; M2: ' . self::month($m2->asof(substr($d, 0, 7))[0]),
            'Razmerje je višje kot pri ' . self::pct($below) . ' % meritev v zadnjih desetih letih.', self::topShare($below), $below);
    }

    private function sbitopGdp(string $asOf): array
    {
        // Rolling sum of four quarters, available from the end of the last quarter.
        $gdp = $this->ts('gdpsi4', function () {
            $q = $this->src->gdpSi();
            ksort($q);
            $k = array_keys($q);
            $out = [];
            foreach ($k as $i => $p) {
                if ($i >= 3 && preg_match('/^(\d{4})-Q(\d)$/', $p, $m)) {
                    $out[date('Y-m-t', strtotime($m[1] . '-' . ($m[2] * 3) . '-01'))] = ($q[$k[$i]] + $q[$k[$i - 1]] + $q[$k[$i - 2]] + $q[$k[$i - 3]]) / 1000;
                }
            }
            return $out;
        });
        $s = $this->ts('sbitopgdp', function () use ($gdp) {
            $out = [];
            foreach ($this->src->sbitop() as $d => $v) {
                if ($g = $gdp->asof($d)) {
                    $out[$d] = $v / $g[1];
                }
            }
            return $out;
        });
        [$d, $v] = $this->at($s, $asOf, 'SBITOP / GDP');
        // Today the newest published quarters apply (they come out about 2 months after the quarter).
        $last = $gdp->asof($d);
        $q = intdiv((int) substr($last[0], 5, 2), 3) . '. četrtletja ' . substr($last[0], 0, 4);
        $below = TS::below($s->window(self::yearsBack($d, 10), $d), $v);
        return self::r($v, $d, 'Indeks: ' . self::date($d) . '; BDP: štiri četrtletja do vključno ' . $q,
            'Razmerje je višje kot pri ' . self::pct($below) . ' % meritev v zadnjih desetih letih.', self::topShare($below), $below);
    }

    private function sbitopTrend(string $asOf): array
    {
        $s = $this->ts('sbitopdev', fn() => TS::devFromMean($this->src->sbitop(), 200));
        [$d, $v] = $this->at($s, $asOf, 'SBITOP 200-day');
        $below = TS::below($s->window(self::yearsBack($d, 10), $d), $v);
        return self::r($v, $d, self::dayLabel($d), 'Odmik je višji kot pri ' . self::pct($below) . ' % meritev v zadnjih desetih letih.', self::up($v, 15, 5), $below);
    }

    private function siSpread(string $asOf): array
    {
        $si = $this->src->ecb('IRS', 'M.SI.L.L40.CI.0000.EUR.N.Z');
        $de = $this->src->ecb('IRS', 'M.DE.L.L40.CI.0000.EUR.N.Z');
        $s = $this->ts('sispread', function () use ($si, $de) {
            $out = [];
            foreach ($si as $m => $v) {
                if (isset($de[$m])) {
                    $out[$m] = $v - $de[$m];
                }
            }
            return $out;
        });
        // A month's average is known once the month is over.
        $prevMonth = date('Y-m', strtotime(substr($asOf, 0, 7) . '-01 -1 month'));
        [$m, $v] = $this->at($s, $prevMonth, 'SI-DE spread');
        $hist = $s->window('2006-12', $m); // since Slovenia joined the euro (2007)
        $above = TS::above($hist, $v);
        $below = TS::below($hist, $v);
        return self::r($v, self::monthEnd($m), 'Mesečno povprečje: ' . self::month($m),
            'Razmik je nižji kot pri ' . self::pct($above) . ' % mesecev od uvedbe evra · Slovenija ' . self::n($si[$m], 2) . ' %, Nemčija ' . self::n($de[$m], 2) . ' %',
            $below <= 10 ? 'red' : ($below <= 30 ? 'amber' : 'green'), 100 - $below);
    }
}
