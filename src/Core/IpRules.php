<?php
declare(strict_types=1);

namespace App\Core;

/**
 * IP lists from Settings → IPs. One entry per line: an address (IPv4/IPv6) or a range in CIDR form (213.172.234.0/24),
 * optionally followed by "# note". Checked against the visitor's real address (ClientIp resolves it behind Cloudflare).
 *  - notrack_ips:   our own offices. Visits are not counted in Statistics, not logged as 404s, and no tracker
 *                   (GA4, Tag Manager, Meta, Google Ads, LinkedIn, Microsoft) loads or receives events.
 *  - blacklist_ips: no access to the site (403), admin and API included.
 */
final class IpRules
{
    public const NOTRACK = 'notrack_ips';
    public const BLACKLIST = 'blacklist_ips';

    private static array $memo = [];

    public static function isNoTrack(?string $ip = null): bool
    {
        return self::matches(self::NOTRACK, $ip);
    }

    public static function isBlocked(?string $ip = null): bool
    {
        return self::matches(self::BLACKLIST, $ip);
    }

    public static function matches(string $setting, ?string $ip = null): bool
    {
        $ip ??= (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $key = "{$setting}|{$ip}";
        if (!array_key_exists($key, self::$memo)) {
            $ranges = array_column(self::parse((string) Settings::get($setting, '')), 'cidr');
            self::$memo[$key] = $ip !== '' && $ranges && ClientIp::inRanges($ip, $ranges);
        }
        return self::$memo[$key];
    }

    /**
     * Text from the settings field → entries. Invalid lines are returned with an error.
     * @return list<array{line: int, text: string, cidr: ?string, error: ?string}>
     */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $i => $raw) {
            $entry = trim(explode('#', $raw, 2)[0]);
            if ($entry === '') {
                continue;
            }
            [$cidr, $error] = self::cidr($entry);
            $out[] = ['line' => $i + 1, 'text' => trim($raw), 'cidr' => $cidr, 'error' => $error];
        }
        return $out;
    }

    /** "1.2.3.4" → "1.2.3.4/32", "2001:db8::/48" stays; invalid → [null, reason]. */
    private static function cidr(string $entry): array
    {
        [$addr, $bits] = array_pad(explode('/', $entry, 2), 2, null);
        if (!filter_var($addr, FILTER_VALIDATE_IP)) {
            return [null, 'not an IP address'];
        }
        $max = str_contains($addr, ':') ? 128 : 32;
        if ($bits === null) {
            return ["{$addr}/{$max}", null];
        }
        if (!ctype_digit($bits) || (int) $bits < 8 || (int) $bits > $max) {
            return [null, "range must end with /8 to /{$max}"];
        }
        return ["{$addr}/{$bits}", null];
    }

    /**
     * Adds one address to a list (404 & Redirects → Blacklist). Returns an error message or null.
     * Refuses invalid addresses, the admin's own address and offices on Notrack; an address already covered is left alone.
     */
    public static function add(string $setting, string $ip, string $note = ''): ?string
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return 'Not an IP address.';
        }
        if ($setting === self::BLACKLIST) {
            if ($ip === (string) ($_SERVER['REMOTE_ADDR'] ?? '')) {
                return "{$ip} is your own address: you would lock yourself out.";
            }
            if (self::isNoTrack($ip)) {
                return "{$ip} is on the Notrack list (our office). Remove it there first.";
            }
        }
        self::$memo = [];
        if (self::matches($setting, $ip)) {
            return null; // already listed
        }
        $note = trim(preg_replace('/[\r\n#]+/', ' ', $note) ?? '');
        $current = rtrim((string) Settings::get($setting, ''));
        Settings::save([$setting => ltrim($current . "\n" . $ip . ($note !== '' ? " # {$note}" : ''))]);
        self::$memo = [];
        return null;
    }

    /** Minimal page for a blocked visitor; nothing else runs. */
    public static function deny(): never
    {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        echo '<!DOCTYPE html><html lang="sl"><meta charset="utf-8"><meta name="robots" content="noindex"><title>Dostop ni mogoč</title>'
            . '<p style="font:16px/1.5 system-ui,sans-serif;margin:15vh auto;max-width:32rem;padding:0 20px">Dostop do te strani z vašega naslova ni mogoč.</p></html>';
        exit;
    }
}
