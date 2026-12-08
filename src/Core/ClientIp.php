<?php
declare(strict_types=1);

namespace App\Core;

/**
 * inc.si runs behind Cloudflare: REMOTE_ADDR is then a Cloudflare edge server. When (and only when) the request really
 * comes from a Cloudflare range, the visitor's address from CF-Connecting-IP becomes REMOTE_ADDR, so login lockouts,
 * the sign-in log and form spam limits see real visitors. A header sent by anyone else is ignored (it could be forged).
 * Ranges: https://www.cloudflare.com/ips/ (update if Cloudflare changes them).
 */
final class ClientIp
{
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public static function fromCloudflare(): void
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $visitor = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($visitor === '' || !filter_var($visitor, FILTER_VALIDATE_IP) || !self::inRanges($remote, self::CLOUDFLARE)) {
            return;
        }
        $_SERVER['REMOTE_ADDR'] = $visitor;
        if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === '' && str_contains((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"')) {
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        }
    }

    public static function inRanges(string $ip, array $ranges): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($ranges as $cidr) {
            [$net, $bits] = explode('/', $cidr);
            $netBin = inet_pton($net);
            if (strlen($netBin) !== strlen($bin)) {
                continue;
            }
            $bytes = intdiv((int) $bits, 8);
            $rest = (int) $bits % 8;
            if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }
            if ($rest === 0 || ((ord($bin[$bytes]) ^ ord($netBin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }
        return false;
    }
}
