<?php
declare(strict_types=1);

namespace App\Cms\Semafor;

/** A time series sorted by date key (Y-m-d or Y-m), with "value as of a day" and history windows. */
final class TS
{
    /** @var list<string> */
    public array $keys;
    /** @var list<float> */
    public array $vals;

    public function __construct(array $data)
    {
        ksort($data);
        $this->keys = array_map('strval', array_keys($data));
        $this->vals = array_map('floatval', array_values($data));
    }

    /** Index of the last key <= $date, or -1. */
    public function index(string $date): int
    {
        $lo = 0;
        $hi = count($this->keys) - 1;
        $ans = -1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if (strcmp($this->keys[$mid], $date) <= 0) {
                $ans = $mid;
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }
        return $ans;
    }

    /** @return array{0: string, 1: float}|null */
    public function asof(string $date): ?array
    {
        $i = $this->index($date);
        return $i < 0 ? null : [$this->keys[$i], $this->vals[$i]];
    }

    /** Values with $from < key <= $to ($from null = from the start). @return list<float> */
    public function window(?string $from, string $to): array
    {
        $end = $this->index($to);
        $start = $from === null ? 0 : $this->index($from) + 1;
        return $end < $start ? [] : array_slice($this->vals, $start, $end - $start + 1);
    }

    public function first(): ?string
    {
        return $this->keys[0] ?? null;
    }

    /** Share (0-100) of $values strictly below $v. */
    public static function below(array $values, float $v): float
    {
        if (!$values) {
            return 50.0;
        }
        $n = 0;
        foreach ($values as $x) {
            $x < $v && $n++;
        }
        return $n / count($values) * 100;
    }

    /** Share (0-100) of $values strictly above $v. */
    public static function above(array $values, float $v): float
    {
        if (!$values) {
            return 50.0;
        }
        $n = 0;
        foreach ($values as $x) {
            $x > $v && $n++;
        }
        return $n / count($values) * 100;
    }

    public static function mean(array $v): float
    {
        return $v ? array_sum($v) / count($v) : 0.0;
    }

    public static function median(array $v): float
    {
        if (!$v) {
            return 0.0;
        }
        sort($v);
        $n = count($v);
        return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    }

    /** Ratio of each value to its trailing N-point mean, as % deviation (first N-1 points dropped). */
    public static function devFromMean(array $data, int $n): array
    {
        ksort($data);
        $k = array_keys($data);
        $v = array_values($data);
        $out = [];
        $sum = 0.0;
        foreach ($v as $i => $x) {
            $sum += $x;
            if ($i >= $n) {
                $sum -= $v[$i - $n];
            }
            if ($i >= $n - 1) {
                $out[$k[$i]] = ($x / ($sum / $n) - 1) * 100;
            }
        }
        return $out;
    }

    /** Trailing N-day mean (or sum) of a daily series, by calendar days: (d-N, d]. */
    public static function rolling(array $data, int $days, bool $sum = false): array
    {
        ksort($data);
        $k = array_keys($data);
        $v = array_values($data);
        $out = [];
        $acc = 0.0;
        $j = 0;
        foreach ($k as $i => $d) {
            $acc += $v[$i];
            $limit = date('Y-m-d', strtotime("{$d} -{$days} days"));
            while ($k[$j] <= $limit) {
                $acc -= $v[$j];
                $j++;
            }
            $out[$d] = $sum ? $acc : $acc / ($i - $j + 1);
        }
        return $out;
    }
}
