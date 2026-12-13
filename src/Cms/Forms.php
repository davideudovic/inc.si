<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Settings;

/**
 * Public forms (Admin → Forms → Forms). A form is any <form action="/obrazec" data-form="KEY"> in a page, plus the
 * newsletter form, whose markup lives here (shown in the footer and with {{block:newsletter}}).
 * Per form: display name (always shown and sent as "inc.si-<name>", see PREFIX) and ONE follow-up flow (flow()):
 * the central lead system (LeadWebhook, Make, which sends any e-mails), the CMS's own thank-you e-mail, or nothing.
 * Never both: a form that goes to Make gets no e-mail from the CMS.
 * The consent texts the visitor ticked are read from the form markup on the server and stored with the submission
 * (consentTexts()), so the GDPR record holds the actual wording, not just "yes" (gdpr_text, sent to Make as gdpr and gdpr_text).
 */
final class Forms
{
    public const NEWSLETTER = 'newsletter';
    public const PLACEHOLDERS = ['{ime}', '{priimek}', '{ime_priimek}', '{email}', '{gdpr_text}', '{site_name}', '{odjava}'];
    /** Every form name starts with this, wherever it is shown or sent. Stored names are kept without it. */
    public const PREFIX = 'inc.si-';
    /** gdpr_text when the consent wording could not be read from the form (never left empty). */
    public const GDPR_FALLBACK = 'Soglasje potrjeno (besedila obrazca ni bilo mogoče prebrati).';
    public const FLOW_MAKE = 'make';
    public const FLOW_EMAIL = 'email';
    public const FLOW_NONE = 'none';

    /** "inc.si-" + the name, whatever is stored (a stored prefix is not doubled). */
    public static function label(string $name): string
    {
        return self::PREFIX . self::bare($name);
    }

    /** The name without the prefix (as stored and edited). */
    public static function bare(string $name): string
    {
        $name = trim($name);
        while (stripos($name, self::PREFIX) === 0) {
            $name = ltrim(substr($name, strlen(self::PREFIX)));
        }
        return $name;
    }

    /** What happens after a submission: make (central lead system), email (CMS thank-you e-mail) or none. Make wins. */
    public static function flow(?array $f): string
    {
        return match (true) {
            !$f => self::FLOW_NONE,
            (bool) $f['lead_system'] => self::FLOW_MAKE,
            (bool) $f['thankyou_enabled'] => self::FLOW_EMAIL,
            default => self::FLOW_NONE,
        };
    }

    /** Form keys get a row the first time they are used. */
    public static function ensure(string $key): void
    {
        Database::connection()->prepare('INSERT IGNORE INTO forms (form_key, name) VALUES (?, ?)')->execute([$key, self::bare($key)]);
    }

    public static function find(string $key): ?array
    {
        $q = Database::connection()->prepare('SELECT * FROM forms WHERE form_key = ?');
        $q->execute([$key]);
        $f = $q->fetch() ?: null;
        return $f ? ['name' => self::label((string) $f['name'])] + $f : null;
    }

    /** Display name with the prefix (falls back to the key). */
    public static function name(string $key): string
    {
        return self::label((string) (self::find($key)['name'] ?? $key));
    }

    /** All forms with submission counts. */
    public static function all(): array
    {
        $rows = Database::connection()->query(
            "SELECT f.*, COUNT(s.id) AS total, MAX(s.created_at) AS last
             FROM forms f LEFT JOIN form_submissions s ON s.form = f.form_key AND s.mail_status <> 'spam'
             GROUP BY f.id ORDER BY total DESC, f.name"
        )->fetchAll();
        return array_map(fn($f) => ['name' => self::label((string) $f['name'])] + $f, $rows);
    }

    /** Newsletter markup + options (show_footer, hide_paths) for the site. */
    public static function newsletter(): ?array
    {
        $f = self::find(self::NEWSLETTER);
        if (!$f || trim((string) $f['markup']) === '') {
            return null;
        }
        return ['body' => (string) $f['markup'], 'data' => json_decode((string) $f['options'], true) ?: []];
    }

    // ---- structure ----------------------------------------------------------------------

    /** Where a form is used: published or draft pages whose body contains it (+ the footer for the newsletter). */
    public static function usedOn(string $key): array
    {
        $q = Database::connection()->prepare("SELECT id, title, path, status FROM content WHERE body LIKE ? ORDER BY path");
        $q->execute(['%data-form="' . addcslashes($key, '%_\\') . '"%']);
        return $q->fetchAll();
    }

    /** First markup of the form: the newsletter's own, or the form in the first page that uses it. */
    public static function markup(string $key): ?string
    {
        if ($key === self::NEWSLETTER) {
            return self::find($key)['markup'] ?? null;
        }
        foreach (self::usedOn($key) as $p) {
            $q = Database::connection()->prepare('SELECT body FROM content WHERE id = ?');
            $q->execute([$p['id']]);
            if (preg_match('#<form\b[^>]*data-form="' . preg_quote($key, '#') . '"[^>]*>.*?</form>#is', (string) $q->fetchColumn(), $m)) {
                return $m[0];
            }
        }
        return null;
    }

    /**
     * Fields of a form, read from its markup.
     * @return array{fields: list<array{name: string, label: string, type: string, required: bool, options: list<string>}>, success: ?string, inline: bool}
     */
    public static function structure(string $html): array
    {
        $out = ['fields' => [], 'success' => null, 'inline' => false];
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        $form = $doc->body->querySelector('form');
        if (!$form) {
            return $out;
        }
        if ($form->hasAttribute('data-success')) {
            $out['success'] = (string) $form->getAttribute('data-success');
            $out['inline'] = true;
        }
        $seen = [];
        foreach ($form->querySelectorAll('input, select, textarea') as $el) {
            $name = (string) $el->getAttribute('name');
            $type = strtolower($el->localName === 'input' ? ((string) $el->getAttribute('type') ?: 'text') : $el->localName);
            if ($name === '' || in_array($type, ['hidden', 'submit', 'button'], true) || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $label = '';
            for ($p = $el->parentElement; $p && !$label; $p = $p->parentElement) {
                if (strtolower($p->localName) === 'label') {
                    $label = trim(preg_replace('/\s+/u', ' ', str_replace('*', '', $p->querySelector('.label')?->textContent ?? $p->textContent)) ?? '');
                }
            }
            $options = [];
            if ($type === 'select') {
                foreach ($el->querySelectorAll('option') as $o) {
                    $options[] = trim($o->textContent);
                }
            }
            $out['fields'][] = ['name' => $name, 'label' => in_array($name, ['consent', 'obvescanje'], true) ? $label : mb_strimwidth($label, 0, 140, '…'), /* consent wording in full */ 'type' => $type, 'required' => $el->hasAttribute('required'), 'options' => $options];
        }
        return $out;
    }

    // ---- consent wording ----------------------------------------------------------------------

    /**
     * The text of the consent checkboxes (consent = GDPR, obvescanje = marketing) as the visitor saw them, read on the
     * server from the form on the page it was sent from (the newsletter from its own markup), never from the request.
     * Links are kept as "text (URL)". @return array<string, string> field name => text
     */
    public static function consentTexts(string $key, string $page): array
    {
        $html = null;
        if ($key !== self::NEWSLETTER) {
            $path = '/' . trim((string) parse_url($page, PHP_URL_PATH), '/');
            $q = Database::connection()->prepare('SELECT body FROM content WHERE path = ? AND body LIKE ? LIMIT 1');
            $q->execute([$path, '%data-form="' . addcslashes($key, '%_\\') . '"%']);
            if (($body = $q->fetchColumn()) !== false && preg_match('#<form\b[^>]*data-form="' . preg_quote($key, '#') . '"[^>]*>.*?</form>#is', (string) $body, $m)) {
                $html = $m[0];
            }
        }
        $html ??= self::markup($key);
        if (!$html) {
            return [];
        }
        $site = rtrim((string) Settings::get('site_url'), '/');
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        $out = [];
        foreach (['consent', 'obvescanje'] as $name) {
            $input = $doc->body->querySelector('input[name="' . $name . '"]');
            for ($p = $input?->parentElement; $p && strtolower($p->localName) !== 'label'; $p = $p->parentElement);
            if ($p) {
                $text = trim(preg_replace('/\s+/u', ' ', self::text($p, $site)) ?? '');
                if ($text !== '') {
                    $out[$name] = $text;
                }
            }
        }
        return $out;
    }

    private static function text(\Dom\Node $node, string $site): string
    {
        $t = '';
        foreach ($node->childNodes as $c) {
            if ($c instanceof \Dom\Text) {
                $t .= $c->textContent;
            } elseif ($c instanceof \Dom\Element && !$c->classList->contains('req') && !in_array(strtolower($c->localName), ['input', 'script', 'style'], true)) {
                $t .= self::text($c, $site);
                if (strtolower($c->localName) === 'a' && ($href = (string) $c->getAttribute('href')) !== '') {
                    $t .= ' (' . (str_starts_with($href, '/') && !str_starts_with($href, '//') ? $site . $href : $href) . ')';
                }
            }
        }
        return $t;
    }

    // ---- thank-you e-mail -------------------------------------------------------------------

    /** Send the form's thank-you e-mail to the visitor (if switched on). @return array{0: bool, 1: string}|null null = not sent */
    public static function sendThankYou(string $key, array $data, ?string $to = null): ?array
    {
        $f = self::find($key);
        $to ??= strtolower(trim((string) ($data['email'] ?? '')));
        if (self::flow($f) !== self::FLOW_EMAIL || trim((string) $f['thankyou_body']) === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        return Mailer::send([$to], self::render((string) $f['thankyou_subject'], $data, $to), self::render((string) $f['thankyou_body'], $data, $to));
    }

    public static function render(string $text, array $data, string $email): string
    {
        $first = trim((string) ($data['ime'] ?? ''));
        $last = trim((string) ($data['priimek'] ?? ''));
        return strtr($text, [
            '{ime}' => $first, '{priimek}' => $last, '{ime_priimek}' => trim("{$first} {$last}"),
            '{email}' => $email, '{gdpr_text}' => (string) ($data['gdpr_text'] ?? ''), '{site_name}' => (string) Settings::get('site_name'), '{odjava}' => self::unsubscribeUrl($email),
        ]);
    }

    // ---- unsubscribe (/odjava) --------------------------------------------------------------

    public static function unsubscribeUrl(string $email): string
    {
        $email = strtolower(trim($email));
        return rtrim((string) Settings::get('site_url'), '/') . '/odjava?e=' . rawurlencode($email) . '&t=' . self::token($email);
    }

    public static function token(string $email): string
    {
        return substr(Crypto::sign('unsubscribe|' . strtolower(trim($email))), 0, 32);
    }

    public static function unsubscribe(string $email): void
    {
        Database::connection()->prepare('INSERT IGNORE INTO email_unsubscribes (email) VALUES (?)')->execute([strtolower(trim($email))]);
    }
}
