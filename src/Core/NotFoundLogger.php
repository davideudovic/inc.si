<?php
declare(strict_types=1);

namespace App\Core;

final class NotFoundLogger
{
    public static function log(string $path): void
    {
        if (Settings::get('log_404') !== '1' || strlen($path) > 500 || self::isIgnored($path) || IpRules::isNoTrack()) {
            return;
        }
        Database::connection()->prepare(
            'INSERT INTO not_found_log (path, last_referrer, last_agent, first_seen_at, last_seen_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE hits = hits + 1, last_referrer = VALUES(last_referrer),
                                     last_agent = VALUES(last_agent), last_seen_at = UTC_TIMESTAMP()'
        )->execute([
            $path,
            mb_substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 500) ?: null,
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
        ]);
    }

    /** Wildcard patterns from settings (one per line, * = anything). Admin paths are never logged. */
    private static function isIgnored(string $path): bool
    {
        if (str_starts_with($path, (string) Config::get('app.admin_path'))) {
            return true;
        }
        foreach (preg_split('/\R/', (string) Settings::get('log_404_ignore')) as $pattern) {
            $pattern = trim($pattern);
            if ($pattern !== '' && fnmatch($pattern, $path)) {
                return true;
            }
        }
        return false;
    }
}
