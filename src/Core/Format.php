<?php
declare(strict_types=1);

namespace App\Core;

/** Locale-aware formatting driven by Settings. */
final class Format
{
    public static function date(?string $datetime, bool $withTime = false): string
    {
        if (!$datetime) {
            return '';
        }
        $tz = new \DateTimeZone(Settings::get('timezone') ?: 'UTC');
        // DB stores UTC.
        $d = (new \DateTimeImmutable($datetime, new \DateTimeZone('UTC')))->setTimezone($tz);
        $fmt = Settings::get('date_format') . ($withTime ? ' ' . Settings::get('time_format') : '');
        return $d->format($fmt);
    }

    public static function number(float|int $n, int $decimals = 0): string
    {
        return number_format((float) $n, $decimals, Settings::get('decimal_separator') ?? ',', Settings::get('thousands_separator') ?? '.');
    }

    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $n = (float) $bytes;
        while ($n >= 1024 && $i < count($units) - 1) {
            $n /= 1024;
            $i++;
        }
        return self::number($n, $i === 0 ? 0 : 1) . ' ' . $units[$i];
    }
}
