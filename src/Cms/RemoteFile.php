<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Download a file from a public https URL (images an assistant passes to POST /api/v1/media, e.g. ChatGPT's file links).
 * Guarded against SSRF: https only, port 443, every address the host resolves to must be public, the connection is pinned
 * to the checked address (no DNS rebinding), at most 3 redirects (each checked again), size and time limits.
 */
final class RemoteFile
{
    /** @return array{0: ?string, 1: string, 2: string} [bytes or null, error, file name from the URL or headers] */
    public static function fetch(string $url, int $maxBytes): array
    {
        for ($hop = 0; $hop <= 3; $hop++) {
            $p = parse_url($url);
            if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || (isset($p['port']) && (int) $p['port'] !== 443) || isset($p['user'])) {
                return [null, 'only public https:// links are accepted', ''];
            }
            $host = $p['host'];
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(
                array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'),
                array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
            if (!$ips) {
                return [null, "the host {$host} does not resolve", ''];
            }
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return [null, 'links to private or local addresses are not allowed', ''];
                }
            }
            $ip = $ips[0];
            $body = '';
            $headers = [];
            $tooBig = false;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE => ["{$host}:443:" . (str_contains($ip, ':') ? "[{$ip}]" : $ip)],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_USERAGENT => 'inc.si-media-import/1.0',
                CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$headers) {
                    if (str_contains($line, ':')) {
                        [$k, $v] = explode(':', $line, 2);
                        $headers[strtolower(trim($k))] = trim($v);
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body, &$tooBig, $maxBytes) {
                    $body .= $chunk;
                    if (strlen($body) > $maxBytes) {
                        $tooBig = true;
                        return 0; // abort
                    }
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            if ($tooBig) {
                return [null, 'the file is larger than ' . round($maxBytes / 1048576) . ' MB', ''];
            }
            if (in_array($code, [301, 302, 303, 307, 308], true) && !empty($headers['location'])) {
                $loc = $headers['location'];
                $url = str_starts_with($loc, 'https://') ? $loc : 'https://' . $host . '/' . ltrim($loc, '/');
                continue;
            }
            if ($code !== 200 || $body === '') {
                return [null, $err !== '' ? $err : "the server answered {$code}", ''];
            }
            $name = '';
            if (preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)/i', $headers['content-disposition'] ?? '', $m)) {
                $name = rawurldecode($m[1]);
            }
            return [$body, '', basename($name !== '' ? $name : (string) ($p['path'] ?? 'file'))];
        }
        return [null, 'too many redirects', ''];
    }
}
