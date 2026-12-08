<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Web tracking config for the public site (Settings → Integrations), consumed by site.js.
 * Trackers are grouped by cookie-consent category: analytics (GA4, GTM) and marketing (ads + pixels).
 * An ID made only of 0 / X (after its prefix) is a placeholder: the tracker is "dry" - no script loads,
 * events are only logged to the console in debug mode.
 */
final class Tracking
{
    /** setting key => [js key, category] */
    private const TRACKERS = [
        'ga4_measurement_id'  => ['ga4', 'analytics'],
        'gtm_container_id'    => ['gtm', 'analytics'],
        'meta_pixel_id'       => ['meta', 'marketing'],
        'google_ads_id'       => ['ads', 'marketing'],
        'linkedin_partner_id' => ['linkedin', 'marketing'],
        'uet_tag_id'          => ['uet', 'marketing'],
    ];

    public static function isPlaceholder(string $id): bool
    {
        $id = preg_replace('/^(G|GTM|AW)-/i', '', trim($id)) ?? '';
        return $id !== '' && preg_match('/^[0X]+$/i', $id) === 1;
    }

    /** @return array{trackers: array<string, array{id: string, dry: bool}>, categories: list<string>, leadLabel: string, liLead: string} */
    public static function config(array $s): array
    {
        $trackers = [];
        $categories = [];
        foreach (self::TRACKERS as $key => [$js, $cat]) {
            $id = trim((string) ($s[$key] ?? ''));
            if ($id === '') {
                continue;
            }
            $trackers[$js] = ['id' => $id, 'dry' => self::isPlaceholder($id)];
            $categories[$cat] = true;
        }
        return [
            'trackers' => $trackers,
            'categories' => array_keys($categories),
            'leadLabel' => trim((string) ($s['google_ads_lead_label'] ?? '')),
            'liLead' => trim((string) ($s['linkedin_lead_conversion_id'] ?? '')),
        ];
    }
}
