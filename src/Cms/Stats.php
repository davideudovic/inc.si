<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Settings;

/**
 * Own visitor statistics (Admin → Statistics, Dashboard).
 *
 * Counting without cookies: the page script reports each view (POST /stats/hit) once the page is visible; the visitor
 * is sha256(daily salt + IP + user agent), the salt changes every day and the old one is thrown away, so visitors can
 * not be linked across days by the hash. The IP is stored with each view (decision 14. 12. 2026, GDPR basis at company level)
 * for Statistics → Visitors and the blacklist. A session = views of one visitor less than 30 minutes apart.
 * Visitors who allow analytics cookies also send a random long-term id (new vs returning).
 * Time on page: the script counts time while the tab is visible and the reader was active in the last 30 s.
 * Bots: crawlers are recognised by user agent when they load a page (they rarely run scripts) and kept apart in
 * stat_bots; automated browsers and visitors with an unreal number of views are moved there too.
 */
final class Stats
{
    public const SESSION_GAP = 1800;
    public const MAX_VIEWS_PER_DAY = 300;     // more from one visitor = automated
    public const MAX_ENGAGED_MS = 1800000;    // 30 minutes per view
    /** [days, label]; today and yesterday are single days (Stats::range). */
    public const PERIODS = ['today' => [1, 'Today'], 'yesterday' => [1, 'Yesterday'], '7d' => [7, 'Last 7 days'], '30d' => [30, 'Last 30 days'], '90d' => [90, 'Last 90 days'], '12m' => [365, 'Last 12 months'], 'all' => [0, 'All time']];

    /** [regex, name, kind]; first match wins. */
    private const BOTS = [
        ['/Googlebot|Google-InspectionTool|GoogleOther|Storebot-Google|AdsBot-Google|Mediapartners-Google|APIs-Google/i', 'Google', 'search'],
        ['/bingbot|BingPreview|msnbot|adidxbot/i', 'Bing', 'search'],
        ['/OAI-SearchBot/i', 'OpenAI search', 'ai'], ['/ChatGPT-User/i', 'ChatGPT (user request)', 'ai'], ['/GPTBot/i', 'OpenAI GPTBot', 'ai'],
        ['/Claude-User/i', 'Claude (user request)', 'ai'], ['/Claude-SearchBot/i', 'Claude search', 'ai'], ['/ClaudeBot|anthropic-ai/i', 'Anthropic ClaudeBot', 'ai'],
        ['/Perplexity-User/i', 'Perplexity (user request)', 'ai'], ['/PerplexityBot/i', 'PerplexityBot', 'ai'],
        ['/Google-Extended|Gemini/i', 'Google Gemini', 'ai'], ['/meta-externalagent|meta-externalfetcher/i', 'Meta AI', 'ai'],
        ['/Applebot/i', 'Applebot', 'search'], ['/Bytespider/i', 'ByteDance', 'ai'], ['/Amazonbot/i', 'Amazonbot', 'ai'], ['/CCBot/i', 'Common Crawl', 'ai'],
        ['/cohere-ai|YouBot|DuckAssistBot|MistralAI|xAI|Grok/i', 'Other AI assistant', 'ai'],
        ['/DuckDuckBot/i', 'DuckDuckGo', 'search'], ['/YandexBot|YandexImages/i', 'Yandex', 'search'], ['/Baiduspider/i', 'Baidu', 'search'],
        ['/SeznamBot/i', 'Seznam', 'search'], ['/PetalBot/i', 'Petal', 'search'], ['/Qwantify|Qwantbot/i', 'Qwant', 'search'],
        ['/AhrefsBot|AhrefsSiteAudit/i', 'Ahrefs', 'seo'], ['/SemrushBot|SiteAuditBot/i', 'Semrush', 'seo'], ['/MJ12bot/i', 'Majestic', 'seo'],
        ['/DotBot|rogerbot/i', 'Moz', 'seo'], ['/Screaming Frog/i', 'Screaming Frog', 'seo'], ['/DataForSeoBot|serpstatbot|BLEXBot|barkrowler/i', 'Other SEO tool', 'seo'],
        ['/facebookexternalhit|facebookcatalog/i', 'Facebook preview', 'social'], ['/Twitterbot/i', 'X preview', 'social'], ['/LinkedInBot/i', 'LinkedIn preview', 'social'],
        ['/Slackbot|Discordbot|TelegramBot|WhatsApp|Viber|SkypeUriPreview|Pinterest/i', 'Chat/social preview', 'social'],
        ['/UptimeRobot|Pingdom|StatusCake|Site24x7|Better Uptime|uptime/i', 'Uptime monitor', 'monitor'],
        ['/Lighthouse|Chrome-Lighthouse|PageSpeed|GTmetrix/i', 'Speed test', 'monitor'],
        ['/HeadlessChrome|PhantomJS|Puppeteer|Playwright|Selenium|Cypress/i', 'Automated browser', 'automated'],
        ['/curl|wget|python-|python\/|httpx|aiohttp|Go-http-client|okhttp|Java\/|libwww|axios|node-fetch|Apache-HttpClient|Guzzle|Scrapy/i', 'Script / HTTP library', 'automated'],
        ['/bot\b|bot\/|crawler|spider|crawl|fetcher|scanner|preview/i', 'Other bot', 'other'],
    ];

    // ---- recognising --------------------------------------------------------------------

    /** @return array{0: string, 1: string}|null [name, kind] */
    public static function bot(string $ua): ?array
    {
        if (trim($ua) === '') {
            return ['No user agent', 'automated'];
        }
        foreach (self::BOTS as [$re, $name, $kind]) {
            if (preg_match($re, $ua)) {
                return [$name, $kind];
            }
        }
        return null;
    }

    public static function logBot(string $name, string $kind, string $path): void
    {
        try {
            Database::connection()->prepare('INSERT INTO stat_bots (day, bot, kind, path, hits) VALUES (?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1')
                ->execute([self::today(), mb_substr($name, 0, 60), $kind, mb_substr($path, 0, 255)]);
        } catch (\Throwable) {
            // statistics must never break a page
        }
    }

    /** A page was served by the CMS (SiteController): log it when a bot loaded it. Humans are counted by the script. */
    public static function pageServed(string $path): void
    {
        if (\App\Core\IpRules::isNoTrack()) {
            return; // Settings → IPs → Notrack
        }
        if (($b = self::bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) !== null) {
            self::logBot($b[0], $b[1], $path);
        }
    }

    // ---- recording ------------------------------------------------------------------------

    /** @return array{0: int, 1: string}|null [view id, token] or null when not counted */
    public static function record(array $in, string $ip, string $ua, string $siteHost): ?array
    {
        $path = self::cleanPath((string) ($in['p'] ?? ''));
        if ($path === null) {
            return null;
        }
        if (self::bot($ua) !== null) {
            return null; // already logged when the page was served (Stats::pageServed)
        }
        if (!empty($in['wd'])) { // navigator.webdriver
            self::logBot('Automated browser', 'automated', $path);
            return null;
        }
        $db = Database::connection();
        $day = self::today();
        $visitor = self::visitorHash($ip, $ua, $siteHost);
        $q = $db->prepare('SELECT session, created_at, (SELECT COUNT(*) FROM stat_views WHERE visitor = ? AND day = ?) AS n FROM stat_views WHERE visitor = ? AND day = ? ORDER BY id DESC LIMIT 1');
        $q->execute([$visitor, $day, $visitor, $day]);
        $last = $q->fetch();
        if ($last && (int) $last['n'] >= self::MAX_VIEWS_PER_DAY) {
            self::logBot('Too many views (likely automated)', 'automated', $path);
            return null;
        }
        $now = time();
        $new = !$last || $now - strtotime($last['created_at'] . ' UTC') > self::SESSION_GAP;
        $session = $new ? substr(hash('sha256', $visitor . $now . random_bytes(4)), 0, 16) : $last['session'];
        [$source, $refHost, $utm] = self::source((string) ($in['r'] ?? ''), (string) ($in['u'] ?? ''), $siteHost);
        [$device, $browser, $os] = self::client($ua, (int) ($in['w'] ?? 0));
        $rid = preg_match('/^[a-f0-9]{16}$/', (string) ($in['vid'] ?? '')) ? (string) $in['vid'] : null;
        $token = bin2hex(random_bytes(8));
        $db->prepare('INSERT INTO stat_views (day, created_at, path, content_id, visitor, ip, session, session_start, returning_id, source, referrer_host, utm_source, utm_medium, utm_campaign, device, browser, os, token)
                      VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$day, $path, self::contentId($path), $visitor, mb_substr($ip, 0, 45) ?: null, $session, (int) $new, $rid, $source,
                      $refHost, $utm['utm_source'] ?? null, $utm['utm_medium'] ?? null, $utm['utm_campaign'] ?? null, $device, $browser, $os, $token]);
        return [(int) $db->lastInsertId(), $token];
    }

    /** The daily visitor id: hash of today's salt, IP and browser. Also used for votes. */
    public static function visitorHash(string $ip, string $ua, string $siteHost): string
    {
        return substr(hash('sha256', self::salt() . "|{$ip}|{$ua}|{$siteHost}"), 0, 16);
    }

    public static function engaged(int $id, string $token, int $ms): void
    {
        if ($id <= 0 || !preg_match('/^[a-f0-9]{16}$/', $token)) {
            return;
        }
        $ms = max(0, min(self::MAX_ENGAGED_MS, $ms));
        Database::connection()->prepare('UPDATE stat_views SET engaged_ms = GREATEST(engaged_ms, ?) WHERE id = ? AND token = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL 1 DAY)')
            ->execute([$ms, $id, $token]);
    }

    private static function cleanPath(string $p): ?string
    {
        $p = (string) parse_url($p, PHP_URL_PATH);
        if ($p === '' || $p[0] !== '/' || strlen($p) > 255 || preg_match('#^/(humanadminportal|api|mcp|oauth|stats|assets|uploads)(/|$)#', $p)) {
            return null;
        }
        return rtrim($p, '/') ?: '/';
    }

    private static function contentId(string $path): ?int
    {
        $db = Database::connection();
        if ($path === '/') {
            return ((int) Settings::get('homepage_content_id')) ?: null;
        }
        $q = $db->prepare("SELECT id FROM content WHERE path = ? AND status = 'published' LIMIT 1");
        $q->execute([$path]);
        return ($id = $q->fetchColumn()) ? (int) $id : null;
    }

    /** @return array{0: string, 1: ?string, 2: array} [source, referrer host, utm] */
    private static function source(string $ref, string $url, string $siteHost): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $utm = array_filter(array_map(fn($k) => isset($q[$k]) ? mb_substr(trim((string) $q[$k]), 0, $k === 'utm_campaign' ? 120 : 80) : null,
            ['utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign']));
        $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $own = preg_replace('/^www\./', '', strtolower($siteHost));
        $medium = strtolower($utm['utm_medium'] ?? '');
        if ($host !== '' && $host === $own) {
            return [$utm ? 'Campaign' : 'Internal', null, $utm];
        }
        $is = fn(string $re) => (bool) preg_match($re, $host);
        $source = match (true) {
            in_array($medium, ['email', 'e-mail', 'newsletter'], true) => 'E-mail',
            $host !== '' && $is('/(^|\.)(chatgpt\.com|chat\.openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|copilot\.microsoft\.com|grok\.com|you\.com|chat\.deepseek\.com|meta\.ai|chat\.mistral\.ai)$/') => 'AI assistants',
            $host !== '' && $is('/(^|\.)(mail\.google\.com|outlook\.(live|office)\.com|mail\.yahoo\.com|webmail\.|posta\.)/') => 'E-mail',
            $host !== '' && $is('/(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com|search\.yahoo\.com|yahoo\.com|ecosia\.org|yandex\.[a-z]+|search\.brave\.com|startpage\.com|qwant\.com|najdi\.si)$/') => 'Search',
            $host !== '' && $is('/(^|\.)(facebook\.com|fb\.com|fb\.me|instagram\.com|t\.co|x\.com|twitter\.com|linkedin\.com|lnkd\.in|youtube\.com|youtu\.be|reddit\.com|tiktok\.com|pinterest\.[a-z.]+|threads\.net|whatsapp\.com|telegram\.org|t\.me|discord\.com)$/') => 'Social',
            $utm !== [] => 'Campaign',
            $host !== '' => 'Referral',
            default => 'Direct',
        };
        return [$source, $host !== '' ? mb_substr($host, 0, 120) : null, $utm];
    }

    /** @return array{0: string, 1: string, 2: string} [device, browser, os] */
    private static function client(string $ua, int $width): array
    {
        $device = match (true) {
            (bool) preg_match('/iPad|Tablet|PlayBook|Silk|Android(?!.*Mobile)/i', $ua) => 'tablet',
            (bool) preg_match('/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone/i', $ua) => 'mobile',
            $width > 0 && $width < 768 => 'mobile',
            default => 'desktop',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung', str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => 'Other',
        };
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS', str_contains($ua, 'Android') => 'Android', str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS', str_contains($ua, 'CrOS') => 'ChromeOS', str_contains($ua, 'Linux') => 'Linux', default => 'Other',
        };
        return [$device, $browser, $os];
    }

    /** Today's salt; a new one each day, the old one is overwritten (visitors can't be linked across days). */
    private static function salt(): string
    {
        $today = self::today();
        $s = json_decode((string) Settings::get('stats_salt'), true);
        if (!is_array($s) || ($s['day'] ?? '') !== $today) {
            $s = ['day' => $today, 'salt' => bin2hex(random_bytes(16))];
            Settings::save(['stats_salt' => json_encode($s)]);
        }
        return (string) $s['salt'];
    }

    public static function today(): string
    {
        return (new \DateTimeImmutable('now', self::tz()))->format('Y-m-d');
    }

    private static function tz(): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) Settings::get('timezone') ?: 'Europe/Ljubljana');
        } catch (\Throwable) {
            return new \DateTimeZone('Europe/Ljubljana');
        }
    }

    // ---- reporting ------------------------------------------------------------------------

    /** First day of a period (null = all time). */
    public static function from(string $period): ?string
    {
        return self::range($period)[0];
    }

    /** @return array{0: ?string, 1: ?string} [first day, last day] of a period; null = open. */
    public static function range(string $period): array
    {
        $now = new \DateTimeImmutable('now', self::tz());
        if ($period === 'yesterday') {
            $y = $now->modify('-1 day')->format('Y-m-d');
            return [$y, $y];
        }
        $days = self::PERIODS[$period][0] ?? 30;
        return [$days ? $now->modify('-' . ($days - 1) . ' days')->format('Y-m-d') : null, null];
    }

    /** Single-day periods (Today, Yesterday): the chart shows hours. */
    public static function singleDay(string $period): ?string
    {
        return in_array($period, ['today', 'yesterday'], true) ? self::range($period)[0] : null;
    }

    private static function where(string $period, string $alias = ''): array
    {
        [$from, $to] = self::range($period);
        $w = ['1=1'];
        $a = [];
        if ($from) { $w[] = "{$alias}day >= ?"; $a[] = $from; }
        if ($to) { $w[] = "{$alias}day <= ?"; $a[] = $to; }
        return [implode(' AND ', $w), $a];
    }

    /** Per day for the last $days days (missing days = 0): day, views, visitors, sessions, avg_s. */
    public static function daily(int $days): array
    {
        $from = (new \DateTimeImmutable('now', self::tz()))->modify('-' . ($days - 1) . ' days');
        $q = Database::connection()->prepare(
            'SELECT day, COUNT(*) AS views, COUNT(DISTINCT visitor) AS visitors, COUNT(DISTINCT session) AS sessions,
                    ROUND(AVG(NULLIF(engaged_ms, 0)) / 1000) AS avg_s
             FROM stat_views WHERE day >= ? GROUP BY day');
        $q->execute([$from->format('Y-m-d')]);
        $rows = [];
        foreach ($q->fetchAll() as $r) {
            $rows[$r['day']] = $r;
        }
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->modify("+{$i} days")->format('Y-m-d');
            $out[] = ['day' => $d, 'views' => (int) ($rows[$d]['views'] ?? 0), 'visitors' => (int) ($rows[$d]['visitors'] ?? 0),
                      'sessions' => (int) ($rows[$d]['sessions'] ?? 0), 'avg_s' => isset($rows[$d]['avg_s']) ? (int) $rows[$d]['avg_s'] : null];
        }
        return $out;
    }

    /** Per hour of one day (site time zone): day = "HH", views, visitors. */
    public static function hourly(string $day): array
    {
        $q = Database::connection()->prepare('SELECT created_at, visitor FROM stat_views WHERE day = ?');
        $q->execute([$day]);
        $views = array_fill(0, 24, 0);
        $visitors = array_fill(0, 24, []);
        $utc = new \DateTimeZone('UTC');
        foreach ($q->fetchAll() as $r) {
            $h = (int) (new \DateTimeImmutable($r['created_at'], $utc))->setTimezone(self::tz())->format('G');
            $views[$h]++;
            $visitors[$h][$r['visitor']] = true;
        }
        $last = $day === self::today() ? (int) (new \DateTimeImmutable('now', self::tz()))->format('G') : 23;
        $out = [];
        for ($h = 0; $h <= $last; $h++) {
            $out[] = ['day' => sprintf('%02d', $h), 'views' => $views[$h], 'visitors' => count($visitors[$h])];
        }
        return $out;
    }

    /**
     * The latest sessions (Statistics → Visitors), newest first: start, end, duration, source, device and the pages
     * in order. A visitor id is the daily hash, so the same person on another day is a different visitor.
     * End = the last view plus the time spent on it.
     */
    public static function sessions(int $limit = 100): array
    {
        $db = Database::connection();
        $since = (new \DateTimeImmutable('now', self::tz()))->modify('-90 days')->format('Y-m-d');
        $q = $db->prepare('SELECT session, MAX(id) AS last_id FROM stat_views WHERE day >= ? GROUP BY session ORDER BY last_id DESC LIMIT ' . max(1, min(500, $limit)));
        $q->execute([$since]);
        $ids = array_column($q->fetchAll(), 'session');
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $q = $db->prepare("SELECT v.id, v.session, v.visitor, v.ip, v.created_at, v.path, v.content_id, v.engaged_ms, v.session_start, v.source, v.referrer_host,
                                  v.utm_source, v.utm_campaign, v.device, v.browser, v.os, v.returning_id, c.title
                           FROM stat_views v LEFT JOIN content c ON c.id = v.content_id WHERE v.session IN ({$in}) ORDER BY v.id");
        $q->execute($ids);
        $by = array_fill_keys($ids, null);
        foreach ($q->fetchAll() as $v) {
            $by[$v['session']]['views'][] = $v;
        }
        $now = time();
        $out = [];
        foreach ($by as $sid => $s) {
            if (!$s) continue;
            $views = $s['views'];
            $first = $views[0];
            $entry = current(array_filter($views, fn($v) => (int) $v['session_start'] === 1)) ?: $first;
            $lastView = end($views);
            $start = strtotime($first['created_at'] . ' UTC');
            $end = strtotime($lastView['created_at'] . ' UTC') + intdiv((int) $lastView['engaged_ms'], 1000);
            $out[] = [
                'session' => $sid, 'visitor' => $first['visitor'], 'ip' => $first['ip'], 'start' => $start, 'end' => $end, 'duration' => max(0, $end - $start),
                'active' => $now - strtotime($lastView['created_at'] . ' UTC') < 300,
                'source' => $entry['source'], 'referrer' => $entry['referrer_host'], 'campaign' => $entry['utm_campaign'] ?: $entry['utm_source'],
                'device' => $first['device'], 'browser' => $first['browser'], 'os' => $first['os'], 'consented' => $first['returning_id'] !== null,
                'pages' => array_map(fn($v) => ['path' => $v['path'], 'title' => $v['title'], 'content_id' => $v['content_id'],
                                                 'at' => strtotime($v['created_at'] . ' UTC'), 'engaged_s' => intdiv((int) $v['engaged_ms'], 1000)], $views),
            ];
        }
        return $out;
    }

    /** Totals for a period. Visitors are counted per day (no cookies), so a person who comes on 3 days counts 3 times. */
    public static function summary(string $period): array
    {
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare(
            "SELECT COUNT(*) AS views, COUNT(DISTINCT day, visitor) AS visitors, COUNT(DISTINCT session) AS sessions,
                    ROUND(AVG(NULLIF(engaged_ms, 0)) / 1000) AS avg_s
             FROM stat_views WHERE {$w}");
        $q->execute($a);
        $s = $q->fetch();
        $q = Database::connection()->prepare("SELECT COUNT(*) AS n, SUM(views = 1) AS single FROM (SELECT session, COUNT(*) AS views FROM stat_views WHERE {$w} GROUP BY session) x");
        $q->execute($a);
        $b = $q->fetch();
        $s['pages_per_session'] = (int) $s['sessions'] ? round((int) $s['views'] / (int) $s['sessions'], 1) : 0;
        $s['single_pct'] = (int) $b['n'] ? round((int) $b['single'] / (int) $b['n'] * 100) : 0;
        return $s;
    }

    /** Most viewed pages: path, title, views, visitors, avg_s. */
    public static function topPages(string $period, int $limit = 20): array
    {
        [$w, $a] = self::where($period, 'v.');
        $q = Database::connection()->prepare(
            "SELECT v.path, MAX(v.content_id) AS content_id, COUNT(*) AS views, COUNT(DISTINCT v.day, v.visitor) AS visitors,
                    ROUND(AVG(NULLIF(v.engaged_ms, 0)) / 1000) AS avg_s, MAX(c.title) AS title
             FROM stat_views v LEFT JOIN content c ON c.id = v.content_id
             WHERE {$w} GROUP BY v.path ORDER BY views DESC LIMIT " . max(1, min(200, $limit)));
        $q->execute($a);
        return $q->fetchAll();
    }

    /** Where sessions came from (their first view). */
    public static function sources(string $period): array
    {
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare("SELECT source, COUNT(*) AS sessions FROM stat_views WHERE {$w} AND session_start = 1 GROUP BY source ORDER BY sessions DESC");
        $q->execute($a);
        return $q->fetchAll();
    }

    public static function referrers(string $period, int $limit = 15): array
    {
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare("SELECT referrer_host AS host, source, COUNT(*) AS sessions FROM stat_views WHERE {$w} AND session_start = 1 AND referrer_host IS NOT NULL
                                              GROUP BY referrer_host, source ORDER BY sessions DESC LIMIT {$limit}");
        $q->execute($a);
        return $q->fetchAll();
    }

    public static function campaigns(string $period): array
    {
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare("SELECT utm_source, utm_medium, utm_campaign, COUNT(*) AS sessions FROM stat_views WHERE {$w} AND session_start = 1 AND utm_source IS NOT NULL
                                              GROUP BY utm_source, utm_medium, utm_campaign ORDER BY sessions DESC LIMIT 20");
        $q->execute($a);
        return $q->fetchAll();
    }

    /** $col: device | browser | os */
    public static function breakdown(string $period, string $col): array
    {
        $col = in_array($col, ['device', 'browser', 'os'], true) ? $col : 'device';
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare("SELECT {$col} AS label, COUNT(DISTINCT day, visitor) AS visitors FROM stat_views WHERE {$w} GROUP BY {$col} ORDER BY visitors DESC");
        $q->execute($a);
        return $q->fetchAll();
    }

    /** New vs returning among visitors who allowed analytics cookies. */
    public static function returning(string $period): array
    {
        [$w, $a] = self::where($period, 'v.');
        $q = Database::connection()->prepare(
            "SELECT COUNT(DISTINCT v.returning_id) AS consented,
                    COUNT(DISTINCT CASE WHEN EXISTS (SELECT 1 FROM stat_views o WHERE o.returning_id = v.returning_id AND o.day < v.day) THEN v.returning_id END) AS returning_n
             FROM stat_views v WHERE {$w} AND v.returning_id IS NOT NULL");
        $q->execute($a);
        return $q->fetch();
    }

    /**
     * Visitors right now: people with a page view in the last $minutes minutes, and the page each one is on
     * (their latest view). Bots and signed-in admins are never in stat_views.
     * @return array{count: int, pages: list<array{path: string, title: ?string, n: int}>}
     */
    public static function active(int $minutes = 5): array
    {
        $q = Database::connection()->prepare(
            "SELECT v.path, MAX(c.title) AS title, COUNT(*) AS n FROM stat_views v
             JOIN (SELECT visitor, MAX(id) AS id FROM stat_views WHERE created_at >= UTC_TIMESTAMP() - INTERVAL ? MINUTE GROUP BY visitor) last ON last.id = v.id
             LEFT JOIN content c ON c.id = v.content_id
             GROUP BY v.path ORDER BY n DESC, v.path LIMIT 10");
        $q->execute([$minutes]);
        $pages = array_map(fn($r) => ['path' => $r['path'], 'title' => $r['title'], 'n' => (int) $r['n']], $q->fetchAll());
        $c = Database::connection()->prepare('SELECT COUNT(DISTINCT visitor) FROM stat_views WHERE created_at >= UTC_TIMESTAMP() - INTERVAL ? MINUTE');
        $c->execute([$minutes]);
        return ['count' => (int) $c->fetchColumn(), 'pages' => $pages];
    }

    public static function bots(string $period): array
    {
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare(
            "SELECT bot, kind, SUM(hits) AS hits, COUNT(DISTINCT path) AS pages,
                    SUBSTRING_INDEX(GROUP_CONCAT(path ORDER BY hits DESC SEPARATOR '\\n'), '\\n', 1) AS top_path
             FROM stat_bots WHERE {$w} GROUP BY bot, kind ORDER BY hits DESC");
        $q->execute($a);
        return $q->fetchAll();
    }

    public static function botTotal(string $period): int
    {
        [$w, $a] = self::where($period);
        $q = Database::connection()->prepare("SELECT COALESCE(SUM(hits), 0) FROM stat_bots WHERE {$w}");
        $q->execute($a);
        return (int) $q->fetchColumn();
    }

    public static function duration(?int $s): string
    {
        if ($s === null) return '-';
        return $s >= 60 ? intdiv($s, 60) . ' min ' . ($s % 60) . ' s' : "{$s} s";
    }
}
