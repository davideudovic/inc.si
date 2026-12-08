<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Line diff for reviewing changes (proposals from the API). HTML is split at tag boundaries first, so a changed
 * paragraph shows as one line. Returns hunks with a little context; long unchanged stretches are collapsed.
 */
final class TextDiff
{
    private const MAX_LINES = 1500;

    /** @return list<array{0: string, 1: string}> [op, line] with op '=' | '-' | '+' | '…' */
    public static function lines(string $old, string $new, int $context = 2): array
    {
        $a = self::split($old);
        $b = self::split($new);
        if (count($a) > self::MAX_LINES || count($b) > self::MAX_LINES) {
            return [['…', 'Too long to compare line by line: ' . count($a) . ' → ' . count($b) . ' lines.']];
        }
        // longest common subsequence table, from the end
        $n = count($a);
        $m = count($b);
        $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
            }
        }
        $ops = [];
        for ($i = $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                $ops[] = ['=', $a[$i]]; $i++; $j++;
            } elseif ($i < $n && ($j >= $m || $l[$i + 1][$j] >= $l[$i][$j + 1])) {
                $ops[] = ['-', $a[$i]]; $i++; // removed lines before added ones
            } else {
                $ops[] = ['+', $b[$j]]; $j++;
            }
        }
        // keep $context unchanged lines around changes
        $keep = [];
        foreach ($ops as $k => [$op]) {
            if ($op !== '=') {
                for ($c = max(0, $k - $context); $c <= min(count($ops) - 1, $k + $context); $c++) {
                    $keep[$c] = true;
                }
            }
        }
        $out = [];
        $gap = false;
        foreach ($ops as $k => $o) {
            if (isset($keep[$k])) {
                $out[] = $o;
                $gap = false;
            } elseif (!$gap) {
                $out[] = ['…', ''];
                $gap = true;
            }
        }
        return $out;
    }

    private static function split(string $s): array
    {
        $s = str_replace("\r\n", "\n", $s);
        $s = preg_replace('/>\s*</', ">\n<", $s) ?? $s;
        return array_values(array_filter(array_map('rtrim', explode("\n", $s)), fn($x) => trim($x) !== ''));
    }
}
