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
 * Per form: display name, "send to the central lead system" (LeadWebhook, Make) and an optional thank-you e-mail to
 * the visitor. Follow-up e-mail sequences are run by the central system, not by the CMS.
 */
final class Forms
{
    public const NEWSLETTER = 'newsletter';
    public const PLACEHOLDERS = ['{ime}', '{priimek}', '{ime_priimek}', '{email}', '{site_name}', '{odjava}'];

    /** Form keys get a row the first time they are used. */
    public static function ensure(string $key): void
    {
        Database::connection()->prepare('INSERT IGNORE INTO forms (form_key, name) VALUES (?, ?)')->execute([$key, $key]);
    }

    public static function find(string $key): ?array
    {
        $q = Database::connection()->prepare('SELECT * FROM forms WHERE form_key = ?');
        $q->execute([$key]);
        return $q->fetch() ?: null;
    }

    /** Display name (falls back to the key). */
    public static function name(string $key): string
    {
        return (string) (self::find($key)['name'] ?? $key);
    }

    /** All forms with submission counts. */
    public static function all(): array
    {
        return Database::connection()->query(
            "SELECT f.*, COUNT(s.id) AS total, MAX(s.created_at) AS last
             FROM forms f LEFT JOIN form_submissions s ON s.form = f.form_key AND s.mail_status <> 'spam'
             GROUP BY f.id ORDER BY total DESC, f.name"
        )->fetchAll();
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
            $out['fields'][] = ['name' => $name, 'label' => mb_strimwidth($label, 0, 140, '…'), 'type' => $type, 'required' => $el->hasAttribute('required'), 'options' => $options];
        }
        return $out;
    }

    // ---- thank-you e-mail -------------------------------------------------------------------

    /** Send the form's thank-you e-mail to the visitor (if switched on). @return array{0: bool, 1: string}|null null = not sent */
    public static function sendThankYou(string $key, array $data, ?string $to = null): ?array
    {
        $f = self::find($key);
        $to ??= strtolower(trim((string) ($data['email'] ?? '')));
        if (!$f || !$f['thankyou_enabled'] || trim((string) $f['thankyou_body']) === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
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
            '{email}' => $email, '{site_name}' => (string) Settings::get('site_name'), '{odjava}' => self::unsubscribeUrl($email),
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
