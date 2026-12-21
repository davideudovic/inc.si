<?php
declare(strict_types=1);

namespace App\Core;

final class NotFoundLogger
{
    /** Hits with IP addresses are personal data: 30 days and the latest 50 per path (decision 14. 12. 2026). */
    public const HIT_DAYS = 30;
    public const HITS_PER_PATH = 50;

    public static function log(string $path): void
    {
        if (Settings::get('log_404') !== '1' || strlen($path) > 500 || self::isIgnored($path) || IpRules::isNoTrack()) {
            return;
        }
        $db = Database::connection();
        $referrer = mb_substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 500) ?: null;
        $agent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;
        $db->prepare(
            'INSERT INTO not_found_log (path, last_referrer, last_agent, first_seen_at, last_seen_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE hits = hits + 1, last_referrer = VALUES(last_referrer),
                                     last_agent = VALUES(last_agent), last_seen_at = UTC_TIMESTAMP()'
        )->execute([$path, $referrer, $agent]);

        // The single hit (time, IP, browser) so scanners can be blacklisted from 404 & Redirects.
        try {
            $id = $db->prepare('SELECT id FROM not_found_log WHERE path = ?');
            $id->execute([$path]);
            if ($logId = (int) $id->fetchColumn()) {
                $db->prepare('INSERT INTO not_found_hits (log_id, ip, user_agent, referrer, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
                   ->execute([$logId, mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), $agent, $referrer]);
                if (random_int(1, 10) === 1) { // keep only the latest hits per path (checked now and then)
                    $db->prepare('DELETE FROM not_found_hits WHERE log_id = ? AND id < (SELECT id FROM (SELECT id FROM not_found_hits WHERE log_id = ? ORDER BY id DESC LIMIT 1 OFFSET ' . (self::HITS_PER_PATH - 1) . ') x)')
                       ->execute([$logId, $logId]);
                }
            }
        } catch (\Throwable) {
            // logging must never break the 404 page
        }
    }

    /** Cron: remove hits older than HIT_DAYS. */
    public static function purgeHits(): int
    {
        return (int) Database::connection()->exec('DELETE FROM not_found_hits WHERE created_at < UTC_TIMESTAMP() - INTERVAL ' . self::HIT_DAYS . ' DAY');
    }

    /**
     * Removed on purpose (Settings → 404 → Gone patterns): the site answers 410 and does not log it.
     * Checked only after content and exact redirects, so a page or a redirect always wins over a pattern.
     */
    public static function isGone(string $path): bool
    {
        return self::matches($path, 'gone_patterns');
    }

    /** One wildcard pattern per line in a setting (* = anything, [0-9] = one digit). */
    private static function matches(string $path, string $setting): bool
    {
        foreach (preg_split('/\R/', (string) Settings::get($setting)) as $pattern) {
            $pattern = trim($pattern);
            if ($pattern !== '' && fnmatch($pattern, $path)) {
                return true;
            }
        }
        return false;
    }

    /** Wildcard patterns from settings (one per line, * = anything). Admin paths are never logged. */
    private static function isIgnored(string $path): bool
    {
        if (str_starts_with($path, (string) Config::get('app.admin_path'))) {
            return true;
        }
        return self::matches($path, 'log_404_ignore');
    }
}
