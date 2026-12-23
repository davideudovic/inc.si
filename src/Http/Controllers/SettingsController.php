<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\MediaLibrary;
use App\Core\Database;
use App\Core\Settings;

final class SettingsController extends AdminController
{
    public const SECTION = 'settings';
    protected ?string $requiredRole = 'admin';

    public const TABS = ['general' => 'General', 'localization' => 'Language & formats', 'seo' => 'SEO', 'email' => 'Email', 'integrations' => 'Integrations', 'media' => 'Media', 'ips' => 'IPs', '404' => '404 tracking'];
    public const LANGUAGES = ['sl' => 'Slovenščina', 'en' => 'English', 'de' => 'Deutsch', 'hr' => 'Hrvatski', 'sr' => 'Srpski', 'bs' => 'Bosanski',
                              'it' => 'Italiano', 'hu' => 'Magyar', 'fr' => 'Français', 'es' => 'Español'];
    public const DATE_FORMATS = ['j. n. Y', 'd. m. Y', 'j. F Y', 'd.m.Y', 'Y-m-d', 'd/m/Y', 'm/d/Y', 'F j, Y'];
    public const TIME_FORMATS = ['H:i', 'G:i', 'g:i A', 'H:i:s'];
    public const CURRENCIES = ['EUR', 'USD', 'GBP', 'CHF', 'HRK', 'RSD', 'BAM', 'HUF'];

    /** Which keys each tab saves (checkboxes listed separately). */
    private const TAB_KEYS = [
        'general' => ['site_name', 'site_tagline', 'site_url', 'homepage_content_id', 'posts_per_page', 'contact_email', 'testing_password'],
        'localization' => ['site_language', 'timezone', 'date_format', 'time_format', 'decimal_separator', 'thousands_separator', 'currency'],
        'seo' => ['title_template', 'default_meta_description', 'default_og_media_id', 'org_name', 'org_logo_media_id', 'social_profiles', 'robots_txt_extra',
                  'org_street', 'org_postcode', 'org_city', 'org_country', 'org_phone', 'org_email', 'org_license', 'org_founded', 'security_email'],
        'email' => ['mail_transport', 'mail_from_email', 'mail_from_name', 'mail_reply_to', 'approval_email', 'smtp_host', 'smtp_port', 'smtp_encryption',
                    'smtp_username'],
        'integrations' => ['google_site_verification', 'bing_site_verification', 'ga4_measurement_id', 'gtm_container_id',
                           'meta_pixel_id', 'google_ads_id', 'google_ads_lead_label', 'linkedin_partner_id', 'linkedin_lead_conversion_id', 'uet_tag_id', 'fred_api_key'],
        'media' => ['image_max_width', 'image_quality'],
        'ips' => ['notrack_ips', 'blacklist_ips'],
        '404' => ['log_404_ignore', 'gone_patterns'],
    ];
    private const CHECKBOXES = ['seo' => ['discourage_indexing', 'sitemap_enabled'], '404' => ['log_404'], 'media' => ['image_optimize'], 'email' => []];

    public function index(): void
    {
        $tab = array_key_exists($t = $this->input('tab'), self::TABS) ? $t : 'general';
        $s = Settings::all();
        $this->render('settings/index', [
            'title' => 'Settings',
            'tab' => $tab,
            's' => $s,
            'pages' => Database::connection()->query(
                "SELECT c.id, c.title, c.path, cat.name AS category FROM content c JOIN categories cat ON cat.id = c.category_id
                 WHERE c.status = 'published' ORDER BY cat.sort_order, c.title"
            )->fetchAll(),
            'ogImage' => $s['default_og_media_id'] ? MediaLibrary::find((int) $s['default_og_media_id']) : null,
            'orgLogo' => $s['org_logo_media_id'] ? MediaLibrary::find((int) $s['org_logo_media_id']) : null,
            'timezones' => \DateTimeZone::listIdentifiers(),
            'submissions' => $tab === 'email' ? $this->submissions() : [],
            'testingPassword' => $tab === 'general' ? \App\Cms\TestingAccess::password() : '',
            'hasPassword' => (string) $s['smtp_password'] !== '',
        ]);
    }

    public function save(): void
    {
        $this->requireCsrf();
        $tab = array_key_exists($t = $this->input('tab'), self::TABS) ? $t : 'general';
        $values = [];
        foreach (self::TAB_KEYS[$tab] as $k) {
            $values[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        foreach (self::CHECKBOXES[$tab] ?? [] as $k) {
            $values[$k] = isset($_POST[$k]) ? '1' : '0';
        }
        if ($tab === 'email') {
            // Password: never shown; empty = keep, checkbox = clear; stored encrypted.
            $pw = (string) ($_POST['smtp_password'] ?? '');
            if (isset($_POST['smtp_password_clear'])) {
                $values['smtp_password'] = '';
            } elseif ($pw !== '') {
                $values['smtp_password'] = \App\Core\Crypto::encrypt($pw);
            }
        }

        $errors = $this->validate($tab, $values);
        if ($errors) {
            $this->redirect("settings/?tab={$tab}", null, implode(' ', $errors));
        }
        if ($tab === 'general') {
            $values['testing_password'] = \App\Core\Crypto::encrypt($values['testing_password']);
        }
        Settings::save($values);
        $this->redirect("settings/?tab={$tab}", 'Settings saved.');
    }

    /** POST settings/test-email - sends a test message to the signed-in user. */
    public function testEmail(): void
    {
        $this->requireCsrf();
        $s = Settings::all();
        [$ok, $err] = \App\Core\Mailer::send([$this->user['email']], "Testno sporočilo – {$s['site_name']}",
            "To je testno sporočilo iz CMS.\n\nNačin: {$s['mail_transport']}\nStrežnik: {$s['smtp_host']}:{$s['smtp_port']} ({$s['smtp_encryption']})\nPošiljatelj: {$s['mail_from_name']} <{$s['mail_from_email']}>");
        $ok ? $this->redirect('settings/?tab=email', "Test email sent to {$this->user['email']}.")
            : $this->redirect('settings/?tab=email', null, "Sending failed: {$err}");
    }

    private function submissions(): array
    {
        $db = Database::connection();
        $days = max(30, (int) Settings::get('form_retention_days'));
        $db->prepare('DELETE FROM form_submissions WHERE created_at < (UTC_TIMESTAMP() - INTERVAL ? DAY)')->execute([$days]);
        return $db->query('SELECT * FROM form_submissions ORDER BY created_at DESC LIMIT 25')->fetchAll();
    }

    private function validate(string $tab, array &$v): array
    {
        $e = [];
        if ($tab === 'ips') {
            foreach (['notrack_ips' => 'Notrack IPs', 'blacklist_ips' => 'Blacklisted IPs'] as $k => $label) {
                $v[$k] = trim(str_replace("\r", '', $v[$k]));
                foreach (\App\Core\IpRules::parse($v[$k]) as $row) {
                    if ($row['error']) $e[] = "{$label}, line {$row['line']} (\"{$row['text']}\"): {$row['error']}.";
                }
            }
            $mine = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $ranges = array_filter(array_column(\App\Core\IpRules::parse($v['blacklist_ips']), 'cidr'));
            if (!$e && $mine !== '' && $ranges && \App\Core\ClientIp::inRanges($mine, $ranges)) {
                $e[] = "Blacklisted IPs include your own address ({$mine}): you would lock yourself out. Remove it first.";
            }
        }
        if ($tab === 'general') {
            if ($v['site_name'] === '') $e[] = 'Site name is required.';
            if (!filter_var($v['site_url'], FILTER_VALIDATE_URL)) $e[] = 'Site URL must be a full URL (https://…).';
            $v['site_url'] = rtrim($v['site_url'], '/');
            $v['posts_per_page'] = (string) max(1, min(100, (int) $v['posts_per_page']));
            if ($v['contact_email'] !== '' && !filter_var($v['contact_email'], FILTER_VALIDATE_EMAIL)) $e[] = 'Contact email is not valid.';
        }
        if ($tab === 'seo' && $v['security_email'] !== '' && !filter_var($v['security_email'], FILTER_VALIDATE_EMAIL)) $e[] = 'Security contact must be an e-mail address.';
        if ($tab === 'localization') {
            if (!array_key_exists($v['site_language'], self::LANGUAGES)) $e[] = 'Unknown language.';
            if (!in_array($v['timezone'], \DateTimeZone::listIdentifiers(), true)) $e[] = 'Unknown timezone.';
            if ($v['date_format'] === '' || $v['time_format'] === '') $e[] = 'Date and time format are required.';
            if (!in_array($v['currency'], self::CURRENCIES, true)) $e[] = 'Unknown currency.';
            $v['thousands_separator'] = $v['thousands_separator'] === 'space' ? ' ' : $v['thousands_separator'];
            if ($v['decimal_separator'] === $v['thousands_separator']) $e[] = 'Decimal and thousands separators must differ.';
        }
        if ($tab === 'email') {
            if (!in_array($v['mail_transport'], ['smtp', 'mail'], true)) $e[] = 'Unknown sending method.';
            if (!filter_var($v['mail_from_email'], FILTER_VALIDATE_EMAIL)) $e[] = 'Sender email is not valid.';
            if ($v['mail_reply_to'] !== '' && !filter_var($v['mail_reply_to'], FILTER_VALIDATE_EMAIL)) $e[] = 'Reply-to email is not valid.';
            if (trim($v['approval_email']) !== '' && count(\App\Core\Mailer::parseList($v['approval_email'])) !== count(array_filter(preg_split('/[,;\s]+/', $v['approval_email'])))) $e[] = 'Approval notifications: one or more addresses are not valid.';
            if (!in_array($v['smtp_encryption'], ['none', 'tls', 'ssl'], true)) $e[] = 'Unknown encryption.';
            if ($v['mail_transport'] === 'smtp' && $v['smtp_host'] === '') $e[] = 'SMTP server is required.';
            $v['smtp_port'] = (string) max(1, min(65535, (int) $v['smtp_port']));
        }
        if ($tab === 'seo') {
            $bad = array_filter(preg_split('/\R/', $v['robots_txt_extra']) ?: [], static fn($l) => trim($l) !== ''
                && !preg_match('/^\s*(#.*|(Allow|Disallow|Crawl-delay|Sitemap|User-agent)\s*:.*)$/i', $l));
            if ($bad) $e[] = 'robots.txt rules must look like "Disallow: /path" (also Allow, User-agent, Crawl-delay, Sitemap, # comment).';
        }
        if ($tab === 'seo' && !str_contains($v['title_template'], '{title}')) {
            $e[] = 'Title template must contain {title}.';
        }
        if ($tab === 'media') {
            $v['image_max_width'] = (string) max(400, min(4000, (int) $v['image_max_width']));
            $v['image_quality'] = (string) max(50, min(95, (int) $v['image_quality']));
        }
        if ($tab === 'integrations') {
            $v['ga4_measurement_id'] = strtoupper($v['ga4_measurement_id']);
            $v['gtm_container_id'] = strtoupper($v['gtm_container_id']);
            if ($v['ga4_measurement_id'] !== '' && !preg_match('/^G-[A-Z0-9]{4,}$/', $v['ga4_measurement_id'])) $e[] = 'GA4 ID looks like G-XXXXXXXXXX.';
            if ($v['gtm_container_id'] !== '' && !preg_match('/^GTM-[A-Z0-9]{4,}$/', $v['gtm_container_id'])) $e[] = 'GTM ID looks like GTM-XXXXXXX.';
            $v['google_ads_id'] = strtoupper($v['google_ads_id']);
            if ($v['google_ads_id'] !== '' && !preg_match('/^AW-\d{6,}$/', $v['google_ads_id'])) $e[] = 'Google Ads ID looks like AW-1234567890.';
            if ($v['google_ads_lead_label'] !== '' && !preg_match('/^[\w-]{6,40}$/', $v['google_ads_lead_label'])) $e[] = 'Google Ads conversion label is the part after the slash in send_to (letters, digits, - and _).';
            $digits = ['meta_pixel_id' => 'Meta Pixel ID is 15 or 16 digits.', 'linkedin_partner_id' => 'LinkedIn Partner ID is digits only.',
                       'linkedin_lead_conversion_id' => 'LinkedIn conversion ID is digits only.', 'uet_tag_id' => 'Microsoft UET tag ID is digits only.'];
            foreach ($digits as $k => $msg) {
                $v[$k] = preg_replace('/\s+/', '', $v[$k]);
                if ($v[$k] !== '' && !preg_match($k === 'meta_pixel_id' ? '/^\d{15,16}$/' : '/^\d{4,12}$/', $v[$k])) $e[] = $msg;
            }
            $v['fred_api_key'] = strtolower(trim($v['fred_api_key']));
            if ($v['fred_api_key'] !== '' && !preg_match('/^[a-f0-9]{32}$/', $v['fred_api_key'])) $e[] = 'FRED API key is 32 letters and digits.';
            // Accept either the bare token or the full <meta> tag pasted from Search Console.
            foreach (['google_site_verification', 'bing_site_verification'] as $k) {
                if (preg_match('/content="([^"]+)"/', $v[$k], $m)) $v[$k] = $m[1];
            }
        }
        return $e;
    }
}
