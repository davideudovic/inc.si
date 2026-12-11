<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Settings;

/**
 * Forwards form submissions to the central lead system (a Make.com webhook), Settings → Email & forms.
 * Only forms listed in lead_webhook_forms are sent (default: posvet). The submission is stored first, so a failed
 * call is retried by bin/cron.php (up to MAX_TRIES within 2 days) and nothing is lost.
 *
 * Payload (JSON): first_name, last_name, email, phone, form_name, form_id, ip, gdpr (required by the receiver),
 * plus marketing_consent, message, contact_method, page_url, submitted_at, submission_id, source.
 * A single name field ("ime" = full name) goes to first_name with last_name empty; the receiver accepts that.
 */
final class LeadWebhook
{
    public const MAX_TRIES = 6;

    public static function enabledFor(string $form): bool
    {
        return self::url() !== '' && in_array($form, self::forms(), true);
    }

    /** @return list<string> form keys */
    public static function forms(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,\s]+/', (string) Settings::get('lead_webhook_forms')) ?: [])));
    }

    public static function url(): string
    {
        $u = trim((string) Settings::get('lead_webhook_url'));
        return preg_match('#^https://[^\s/]+/\S*$#', $u) ? $u : '';
    }

    /** Send one stored submission; records the result on the row. */
    public static function send(int $id): bool
    {
        $db = Database::connection();
        $q = $db->prepare('SELECT * FROM form_submissions WHERE id = ?');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!$row || $row['mail_status'] === 'spam' || ($url = self::url()) === '') {
            return false;
        }
        [$ok, $err] = self::post($url, self::payload($row));
        $db->prepare('UPDATE form_submissions SET webhook_status = ?, webhook_tries = webhook_tries + 1, webhook_error = ? WHERE id = ?')
           ->execute([$ok ? 'sent' : 'failed', $ok ? null : mb_substr($err, 0, 500), $id]);
        return $ok;
    }

    /** Cron: retry failed sends (newest 2 days, at most MAX_TRIES each). @return array{sent: int, failed: int} */
    public static function retryDue(): array
    {
        $out = ['sent' => 0, 'failed' => 0];
        if (self::url() === '') {
            return $out;
        }
        $ids = Database::connection()->prepare("SELECT id FROM form_submissions WHERE webhook_status = 'failed' AND webhook_tries < ? AND created_at > (UTC_TIMESTAMP() - INTERVAL 2 DAY) ORDER BY id LIMIT 20");
        $ids->execute([self::MAX_TRIES]);
        foreach ($ids->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            self::send((int) $id) ? $out['sent']++ : $out['failed']++;
        }
        return $out;
    }

    public static function payload(array $row): array
    {
        $d = json_decode((string) $row['data'], true) ?: [];
        $first = trim((string) ($d['ime'] ?? $d['first_name'] ?? $d['name'] ?? ''));
        $last = trim((string) ($d['priimek'] ?? $d['last_name'] ?? ''));
        $site = rtrim((string) Settings::get('site_url'), '/');
        $consentAt = preg_match('/\((\d{4}-\d\d-\d\d \d\d:\d\d) UTC\)/', (string) ($d['consent'] ?? ''), $m) ? $m[1] . ':00' : (string) $row['created_at'];
        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => (string) ($d['email'] ?? ''),
            'phone' => (string) ($d['telefon'] ?? $d['phone'] ?? ''),
            'form_name' => Automations::formName((string) $row['form']),
            'form_id' => (string) $row['form'],
            'ip' => (string) $row['ip'],
            'gdpr' => ($d['consent'] ?? '') !== '',
            'gdpr_at' => gmdate('c', strtotime($consentAt . ' UTC')),
            'marketing_consent' => ($d['obvescanje'] ?? '') === 'da',
            'message' => (string) ($d['sporocilo'] ?? $d['message'] ?? ''),
            'contact_method' => (string) ($d['oblika'] ?? ''),
            'page_url' => $site . (string) $row['page'],
            'submitted_at' => gmdate('c', strtotime($row['created_at'] . ' UTC')),
            'submission_id' => (int) $row['id'],
            'source' => 'inc.si',
        ];
    }

    /** @return array{0: bool, 1: string} */
    private static function post(string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json, text/plain'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'inc.si-cms',
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if ($code >= 200 && $code < 300) {
            return [true, ''];
        }
        return [false, $err !== '' ? $err : "HTTP {$code}: " . mb_substr(trim(strip_tags($body)), 0, 200)];
    }
}
