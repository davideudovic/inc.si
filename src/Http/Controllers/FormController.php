<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Forms;
use App\Cms\LeadWebhook;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Response;
use App\Core\Settings;

/**
 * Public form endpoint: POST /obrazec. Any <form action="/obrazec"> in content works (see Design → Forms).
 * Anti-spam without CAPTCHA/cookies: honeypot + signed time token + per-IP rate limit.
 * Every submission is stored (so a lead is never lost if email fails), then emailed to Settings → Email recipients.
 * Forms with data-success (newsletter, e-books) show their thank-you in place; others go to the thank-you page.
 * Per form (Admin → Forms → Forms) exactly one follow-up flow: the central lead system (Make, LeadWebhook), which runs
 * any e-mails to the visitor, OR the CMS's own thank-you e-mail, OR nothing (Forms::flow). Never both.
 * The consent wording the visitor ticked is stored with the submission (gdpr_text, marketing_consent_text).
 */
final class FormController
{
    private const RESERVED = ['_form', '_token', '_page', '_anchor', '_inline', 'website'];
    private const MAX_FIELDS = 30;
    private const MAX_LEN = 5000;
    private const MIN_SECONDS = 3;
    private const RATE_LIMIT = 5;          // submissions …
    private const RATE_WINDOW = 600;       // … per IP per 10 minutes
    /** Sign-up forms: notification subject names the address instead of a person. */
    private const SIGNUP = ['newsletter'];

    /** Hidden fields injected into every <form action="/obrazec"> when the page is rendered. */
    public static function hiddenFields(string $form, string $page, string $anchor = '', bool $inline = false): string
    {
        $ts = (string) time();
        $token = $ts . '.' . Crypto::sign($ts . '|' . $form);
        $e = static fn($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_form" value="' . $e($form) . '">'
             . '<input type="hidden" name="_token" value="' . $e($token) . '">'
             . '<input type="hidden" name="_page" value="' . $e($page) . '">'
             . ($anchor !== '' ? '<input type="hidden" name="_anchor" value="' . $e($anchor) . '">' : '') // result shown at this form
             . ($inline ? '<input type="hidden" name="_inline" value="1">' : '') // thank-you in place, not on the thank-you page
             . '<div aria-hidden="true" style="position:absolute;left:-9999px"><label>Spletna stran<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
    }

    public function submit(): void
    {
        $s = Settings::all();
        $form = preg_replace('/[^\w-]/', '', (string) ($_POST['_form'] ?? 'kontakt')) ?: 'kontakt';
        $page = (string) ($_POST['_page'] ?? '/');
        $page = str_starts_with($page, '/') && !str_starts_with($page, '//') ? $page : '/';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $db = Database::connection();
        $db->prepare('DELETE FROM form_submissions WHERE created_at < (UTC_TIMESTAMP() - INTERVAL ? DAY)')
           ->execute([max(30, (int) $s['form_retention_days'])]); // GDPR retention

        // --- spam checks (bots get a fake success so they learn nothing)
        $spam = trim((string) ($_POST['website'] ?? '')) !== '';
        [$ts, $sig] = explode('.', (string) ($_POST['_token'] ?? ''), 2) + [1 => ''];
        $age = time() - (int) $ts;
        $tokenOk = ctype_digit($ts) && hash_equals(Crypto::sign($ts . '|' . $form), $sig) && $age <= 86400;
        if (!$tokenOk) {
            $this->back($page, $form, 'napaka', 'potekel');
        }
        if ($spam || $age < self::MIN_SECONDS) {
            $this->store($form, ['_spam' => $spam ? 'honeypot' : 'too-fast'], $page, $ip, 'spam', null);
            $this->back($page, $form, 'ok');
        }
        $recent = $db->prepare('SELECT COUNT(*) FROM form_submissions WHERE ip = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL ? SECOND)');
        $recent->execute([$ip, self::RATE_WINDOW]);
        if ((int) $recent->fetchColumn() >= self::RATE_LIMIT) {
            $this->back($page, $form, 'napaka', 'omejitev');
        }

        // --- collect fields
        $data = [];
        foreach ($_POST as $k => $v) {
            if (in_array($k, self::RESERVED, true) || count($data) >= self::MAX_FIELDS) {
                continue;
            }
            $key = mb_substr(preg_replace('/[^\w-]/u', '', (string) $k) ?: 'polje', 0, 60);
            if (in_array($key, ['gdpr_text', 'marketing_consent_text'], true)) {
                continue; // set by the server below, never taken from the request
            }
            $val = is_array($v) ? implode(', ', array_map('strval', $v)) : (string) $v;
            $data[$key] = mb_substr(trim($val), 0, self::MAX_LEN);
        }

        // --- validation
        if (($data['consent'] ?? '') === '') {
            $this->back($page, $form, 'napaka', 'soglasje');
        }
        $email = $data['email'] ?? '';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->back($page, $form, 'napaka', 'email');
        }
        $signup = in_array($form, self::SIGNUP, true);
        $inline = ($_POST['_inline'] ?? '') === '1';
        $flow = Forms::flow(Forms::find($form));
        if (($inline || $flow === Forms::FLOW_EMAIL) && $email === '') {
            $this->back($page, $form, 'napaka', 'email');
        }
        if ($email === '' && ($data['telefon'] ?? '') === '') {
            $this->back($page, $form, 'napaka', 'kontakt');
        }
        $data['consent'] = 'da (' . gmdate('Y-m-d H:i') . ' UTC)';
        $texts = Forms::consentTexts($form, $page);
        $data['gdpr_text'] = $texts['consent'] ?? Forms::GDPR_FALLBACK; // the wording the visitor ticked (sent to Make as gdpr)
        if (($data['obvescanje'] ?? '') === 'da') {
            $data['marketing_consent_text'] = $texts['obvescanje'] ?? '';
        }

        // --- send
        $recipients = Mailer::parseList((string) $s['form_recipients']);
        Forms::ensure($form);
        $label = Forms::name($form);
        $lines = ["Obrazec: {$label}", 'Stran: ' . rtrim($s['site_url'], '/') . $page, 'Čas: ' . (new \DateTimeImmutable('now', new \DateTimeZone($s['timezone'])))->format('j. n. Y H:i'), ''];
        $known = ['consent' => 'Soglasje (GDPR)', 'gdpr_text' => 'Besedilo soglasja (gdpr_text)', 'obvescanje' => 'Obveščanje', 'marketing_consent_text' => 'Besedilo soglasja za obveščanje (marketing_consent_text)'];
        foreach ($data as $k => $v) {
            $lines[] = ($known[$k] ?? mb_convert_case(str_replace(['_', '-'], ' ', $k), MB_CASE_TITLE)) . ': ' . $v;
        }
        $name = trim(($data['ime'] ?? $data['name'] ?? '') . ' ' . ($data['priimek'] ?? ''));
        [$ok, $err] = $recipients
            ? Mailer::send($recipients, ($signup ? "Nova prijava na e-novice – {$s['site_name']}: {$email}" : "{$label} – {$s['site_name']}" . ($name ? ": {$name}" : '')), implode("\n", $lines), $email ?: null, $name)
            : [false, 'No recipients configured (Settings → Email).'];
        $id = $this->store($form, $data, $page, $ip, $ok ? 'sent' : 'failed', $ok ? null : $err);
        if ($flow === Forms::FLOW_MAKE) {
            if (LeadWebhook::url() !== '') {
                LeadWebhook::send($id); // central lead system (Make); failures are retried by bin/cron.php
            }
        } elseif ($flow === Forms::FLOW_EMAIL) {
            Forms::sendThankYou($form, $data); // the CMS's own thank-you e-mail
        }

        // The lead is stored even if email failed → the visitor always sees success.
        if (!$inline && $s['form_success_content_id'] !== '') {
            $p = $db->prepare("SELECT path FROM content WHERE id = ? AND status = 'published'");
            $p->execute([(int) $s['form_success_content_id']]);
            if ($path = $p->fetchColumn()) {
                Response::redirect($path . (str_contains($path, '?') ? '&' : '?') . 'oddano=' . rawurlencode($form), 303); // site.js: lead event, then strips it
            }
        }
        $this->back($page, $form, 'ok');
    }

    /**
     * GET /odjava?e=…&t=… (link in marketing e-mails): confirm page with a button. POST does the unsubscribe,
     * so link scanners in mail systems cannot unsubscribe people by opening the link.
     */
    public function unsubscribe(): void
    {
        $email = strtolower(trim((string) ($_REQUEST['e'] ?? '')));
        $token = (string) ($_REQUEST['t'] ?? '');
        $site = new SiteController();
        $e = static fn($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !hash_equals(Forms::token($email), $token)) {
            $site->message('Povezava ni veljavna', '<p>Povezava za odjavo je nepopolna ali napačna. Za odjavo nam pišite na <a href="mailto:info@incrementum.si">info@incrementum.si</a>.</p>', 400);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Forms::unsubscribe($email);
            $site->message('Odjava je uspela', '<p>Naslova <strong>' . $e($email) . '</strong> ne bomo več obveščali. Če ste se odjavili po pomoti, se lahko kadarkoli znova prijavite na e-novice.</p><div class="hero-actions"><a class="btn btn-primary" href="/">Na domačo stran</a></div>');
            return;
        }
        $site->message('Odjava od obveščanja', '<p>Ali res ne želite več prejemati obvestil na naslov <strong>' . $e($email) . '</strong>?</p>'
            . '<form method="post" action="/odjava"><input type="hidden" name="e" value="' . $e($email) . '"><input type="hidden" name="t" value="' . $e($token) . '">'
            . '<div class="hero-actions"><a class="btn btn-outline" href="/">Ostanem prijavljen</a> <button type="submit" class="btn btn-primary">Odjavi me</button></div></form>');
    }

    private function store(string $form, array $data, string $page, string $ip, string $status, ?string $err): int
    {
        $db = Database::connection();
        $db->prepare(
            'INSERT INTO form_submissions (form, data, page, ip, user_agent, mail_status, mail_error) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$form, json_encode($data, JSON_UNESCAPED_UNICODE), mb_substr($page, 0, 500), $ip,
                    mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $status, $err ? mb_substr($err, 0, 500) : null]);
        return (int) $db->lastInsertId();
    }

    private function back(string $page, string $form, string $result, string $reason = ''): never
    {
        $q = 'obrazec=' . $result . ($reason ? '&razlog=' . $reason : '');
        $sep = str_contains($page, '?') ? '&' : '?';
        $anchor = preg_match('/^[\w-]{1,80}$/', (string) ($_POST['_anchor'] ?? '')) ? $_POST['_anchor'] : 'obrazec-' . $form;
        Response::redirect($page . $sep . $q . '#' . $anchor, 303);
    }
}
