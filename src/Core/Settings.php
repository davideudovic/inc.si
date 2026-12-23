<?php
declare(strict_types=1);

namespace App\Core;

/** Key/value site settings with defaults. */
final class Settings
{
    public const DEFAULTS = [
        // General
        'site_name'            => 'Inc.si',
        'site_tagline'         => '',
        'site_url'             => 'https://inc.si',
        'homepage_content_id'  => '',
        'posts_per_page'       => '10',
        'contact_email'        => '',
        'testing_password'     => '',   // testing sections (/test), stored encrypted; '' = closed (App\Cms\TestingAccess)
        // Localization
        'site_language'        => 'sl',
        'timezone'             => 'Europe/Ljubljana',
        'date_format'          => 'j. n. Y',
        'time_format'          => 'H:i',
        'decimal_separator'    => ',',
        'thousands_separator'  => '.',
        'currency'             => 'EUR',
        // SEO
        'title_template'       => '{title} | {site}',
        'default_meta_description' => '',
        'default_og_media_id'  => '',
        'discourage_indexing'  => '0',
        'sitemap_enabled'      => '1',
        'robots_txt_extra'     => '',
        'org_name'             => 'Incrementum',
        'org_logo_media_id'    => '',
        'org_street'           => 'Špruha 19',
        'org_postcode'         => '1236',
        'org_city'             => 'Trzin',
        'org_country'          => 'SI',
        'org_phone'            => '+386 41 344 973',
        'org_email'            => 'info@incrementum.si',
        'org_license'          => 'ATVP 4092-1/2025-20 (MiCA)',
        'org_founded'          => '2018',
        'social_profiles'      => '',
        // Integrations
        'google_site_verification' => '',
        'bing_site_verification'   => '',
        'ga4_measurement_id'   => '',
        'gtm_container_id'     => '',
        'meta_pixel_id'        => '',
        'google_ads_id'        => '',
        'google_ads_lead_label' => '',
        'linkedin_partner_id'  => '',
        'linkedin_lead_conversion_id' => '',
        'uet_tag_id'           => '',
        'api_rules'            => '',   // Admin → API → Instructions: site rules for AI assistants ('' = ApiGuide::DEFAULT_RULES)
        'image_optimize'       => '1',  // Settings → Media: JPG/PNG → WebP on upload (ImageOptimizer)
        'image_max_width'      => '1600',
        'image_quality'        => '82',
        'fred_api_key'         => '',   // optional: S&P 500 fallback for live market data (MarketData)
        // Email (outgoing) + forms
        'mail_transport'       => 'smtp',          // smtp | mail
        'mail_from_email'      => 'info@incrementum.si',
        'mail_from_name'       => 'Inc.si',
        'mail_reply_to'        => '',
        'approval_email'       => 'spletnastran@inc.si', // content from the API that waits for approval
        'lead_webhook_url'     => '',                    // central lead system (Make webhook); empty = off
        'stats_salt'           => '',                    // Stats: today's salt for visitor hashes (replaced daily)
        'smtp_host'            => '127.0.0.1',     // local default: DDEV Mailpit
        'smtp_port'            => '1025',
        'smtp_encryption'      => 'none',          // none | tls | ssl
        'smtp_username'        => '',
        'smtp_password'        => '',              // stored encrypted (Crypto)
        'form_recipients'      => 'info@incrementum.si',
        'form_success_content_id' => '',
        'form_retention_days'  => '365',
        'market_last_run'      => '',   // MarketData::update (UTC)
        'market_log'           => '',
        'semafor_last_run'     => '',   // App\Cms\Semafor\Updater (UTC): Tržni semafor in Content → Data
        'semafor_log'          => '',
        'cron_last_run'        => '',   // bin/cron.php (UTC); Forms → Settings warns when it is stale (lead system retries)
        // IPs (Settings → IPs, App\Core\IpRules): one address or CIDR range per line, "# note" allowed
        'notrack_ips'          => '',   // our offices: no statistics, 404 log or trackers
        'blacklist_ips'        => '',   // no access to the site (403)
        // 404
        'security_email'       => 'spletnastran@inc.si', // /.well-known/security.txt (Settings → SEO)
        'log_404'              => '1',
        'log_404_ignore'       => "/wp-*\n*.php\n/.env\n/.git*",
        // Old URLs removed on purpose (old WordPress tag and date archives): 410 Gone, not written to the 404 log.
        'gone_patterns'        => "/tag/*\n/[12][0-9][0-9][0-9]/*",
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = Database::connection()->query('SELECT name, value FROM settings')->fetchAll(\PDO::FETCH_KEY_PAIR);
            self::$cache = array_merge(self::DEFAULTS, $rows);
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::all()[$key] ?? $default;
    }

    public static function save(array $values): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)'
        );
        foreach ($values as $k => $v) {
            if (array_key_exists($k, self::DEFAULTS)) {
                $stmt->execute([$k, (string) $v]);
            }
        }
        self::$cache = null;
    }
}
