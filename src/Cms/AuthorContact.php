<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Public contact details of an author (users.contact JSON), shown only when users.contact_enabled = 1
 * ("Available to contact"). One registry for the admin form, validation, links on the site and structured data:
 * to add a channel, add it to CHANNELS and give it a case in href().
 */
final class AuthorContact
{
    /** key => [admin label, kind, Tabler icon, public label (null = the value itself), admin placeholder] */
    public const CHANNELS = [
        'email'    => ['E-mail', 'email', 'mail', null, 'ime.priimek@incrementum.si'],
        'phone'    => ['Phone', 'phone', 'phone', null, '031 373 776'],
        'whatsapp' => ['WhatsApp', 'phone', 'brand-whatsapp', 'WhatsApp', '031 373 776'],
        'viber'    => ['Viber', 'phone', 'brand-viber', 'Viber', '031 373 776'],
        'telegram' => ['Telegram', 'telegram', 'brand-telegram', 'Telegram', '031 373 776 or @username'],
        'signal'   => ['Signal', 'phone', 'brand-signal', 'Signal', '031 373 776'],
        'linkedin' => ['LinkedIn', 'url', 'brand-linkedin', 'LinkedIn', 'https://www.linkedin.com/in/...'],
        'x'        => ['X', 'handle', 'brand-x', 'X', '@username'],
        'tiktok'   => ['TikTok', 'tiktok', 'brand-tiktok', 'TikTok', '@username or https://www.tiktok.com/@username'],
        'booking'  => ['Booking link', 'url', 'calendar-event', 'Rezervirajte termin', 'https://...'],
    ];

    /** Stored JSON → [key => value], only known, non-empty channels. */
    public static function decode(?string $json): array
    {
        $data = json_decode((string) $json, true);
        return is_array($data) ? array_filter(array_intersect_key($data, self::CHANNELS), static fn($v) => is_string($v) && $v !== '') : [];
    }

    /**
     * Admin input → [values to store, error|null]. Values are kept as typed (phone numbers stay readable);
     * each is checked so it can become a working link.
     * @param array<string, mixed> $input
     * @return array{0: array<string, string>, 1: ?string}
     */
    public static function fromInput(array $input): array
    {
        $out = [];
        foreach (self::CHANNELS as $key => [$label, $kind]) {
            $v = trim(preg_replace('/\s+/u', ' ', (string) ($input[$key] ?? '')) ?? '');
            if ($v === '') {
                continue;
            }
            $v = mb_substr($v, 0, 300);
            if (self::href($key, $v) === null) {
                $hint = match ($kind) {
                    'email' => 'a valid e-mail address',
                    'phone' => 'a phone number, e.g. 031 373 776 or +386 31 373 776',
                    'telegram' => 'a phone number or a @username',
                    'url' => 'a full https:// address',
                    'handle' => 'a @username',
                    'tiktok' => 'a @username or a https://www.tiktok.com/@username address',
                };
                return [$out, "{$label}: enter {$hint}."];
            }
            $out[$key] = $v;
        }
        return [$out, null];
    }

    /** Link for one channel, or null when the value cannot make one. */
    public static function href(string $key, string $v): ?string
    {
        $kind = self::CHANNELS[$key][1] ?? null;
        if ($kind === 'email') {
            return filter_var($v, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $v : null;
        }
        if ($kind === 'url') {
            $ok = filter_var($v, FILTER_VALIDATE_URL) && preg_match('#^https://#i', $v);
            return $ok ? $v : null;
        }
        if ($kind === 'handle') {
            return preg_match('/^@?([A-Za-z0-9_]{1,15})$/', $v, $m) ? 'https://x.com/' . $m[1] : null;
        }
        if ($kind === 'tiktok') {
            $ok = preg_match('#^(?:https://(?:www\.)?tiktok\.com/)?@?([A-Za-z0-9_.]{2,24})/?$#i', $v, $m) && !str_ends_with($m[1], '.');
            return $ok ? 'https://www.tiktok.com/@' . $m[1] : null;
        }
        if ($kind === 'telegram' && preg_match('/^@([A-Za-z0-9_]{5,32})$/', $v, $m)) {
            return 'https://t.me/' . $m[1];
        }
        $n = self::e164($v);
        if ($n === null) {
            return null;
        }
        $digits = substr($n, 1);
        return match ($key) {
            'phone' => 'tel:' . $n,
            'whatsapp' => 'https://wa.me/' . $digits,
            'viber' => 'viber://chat?number=%2B' . $digits,
            'telegram' => 'https://t.me/' . $n,
            'signal' => 'https://signal.me/#p/' . $n,
            default => null,
        };
    }

    /** "031 373 776", "+386 31 373 776", "00386…" → "+38631373776"; numbers without a country code are Slovenian. */
    public static function e164(string $v): ?string
    {
        if (!preg_match('/^\+?[\d\s\/().-]+$/', $v)) {
            return null;
        }
        $d = preg_replace('/\D/', '', $v) ?? '';
        if (str_starts_with($v, '+')) {
            $n = '+' . $d;
        } elseif (str_starts_with($d, '00')) {
            $n = '+' . substr($d, 2);
        } elseif (str_starts_with($d, '0')) {
            $n = '+386' . substr($d, 1);
        } else {
            return null;
        }
        return preg_match('/^\+[1-9]\d{7,14}$/', $n) ? $n : null;
    }

    /**
     * Links for the site, in CHANNELS order; empty unless the author is available to contact.
     * @return list<array{key: string, href: string, icon: string, text: string, aria: string, external: bool}>
     */
    public static function links(array $user): array
    {
        if (empty($user['contact_enabled'])) {
            return [];
        }
        $links = [];
        foreach (self::decode($user['contact'] ?? null) as $key => $v) {
            $href = self::href($key, $v);
            if ($href === null) {
                continue;
            }
            [, $kind, $icon, $public] = self::CHANNELS[$key];
            $text = $public ?? $v;
            $aria = match ($key) {
                'email' => 'Pišite na ' . $v,
                'phone' => 'Pokličite ' . $v,
                'booking' => 'Rezervirajte termin',
                'linkedin' => 'Profil na LinkedInu',
                'x' => 'Profil na omrežju X',
                'tiktok' => 'Profil na TikToku',
                default => 'Pišite prek aplikacije ' . $public,
            };
            $links[] = ['key' => $key, 'href' => $href, 'icon' => $icon, 'text' => $text, 'aria' => $aria,
                        'external' => str_starts_with($href, 'https://')];
        }
        return $links;
    }

    /** schema.org Person properties: email, telephone, sameAs (only when available to contact). */
    public static function schema(array $user): array
    {
        if (empty($user['contact_enabled'])) {
            return [];
        }
        $c = self::decode($user['contact'] ?? null);
        $same = array_values(array_filter([
            isset($c['linkedin']) ? self::href('linkedin', $c['linkedin']) : null,
            isset($c['x']) ? self::href('x', $c['x']) : null,
            isset($c['tiktok']) ? self::href('tiktok', $c['tiktok']) : null,
        ]));
        return array_filter([
            'email' => isset($c['email']) && filter_var($c['email'], FILTER_VALIDATE_EMAIL) ? $c['email'] : null,
            'telephone' => isset($c['phone']) ? self::e164($c['phone']) : null,
            'sameAs' => $same ?: null,
        ]);
    }
}
