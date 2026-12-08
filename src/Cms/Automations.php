<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Settings;

/**
 * E-mail automations for form submissions (Admin → Forms → Automations): sequences of e-mails.
 *
 * An automation is triggered by one form and holds ordered steps (email_automation_steps). Step 1 is planned when
 * the form is stored, waiting its delay after the submission; when a step has gone out, the next one is planned,
 * waiting its delay after that e-mail (email_queue = plan + send log). Immediate e-mails are sent right away by
 * FormController; the rest by `php bin/cron.php` (every 5 minutes) and, as a fallback, whenever an admin opens Forms.
 * A sequence stops for a person when: the automation is switched off, the same address sends one of the automation's
 * stop forms (e.g. posvet), a step was removed, consent is missing or the address unsubscribed, or an e-mail failed for good.
 * Steps after the first always need marketing consent (follow-ups) and carry an unsubscribe link ({odjava}).
 * Files (PDFs from Media) are never attached: they go out as download links, at {prenos} or appended at the end.
 */
final class Automations
{
    private const MAX_ATTEMPTS = 3;
    private const RETRY_MINUTES = 15;
    public const MAX_STEPS = 12;
    public const PLACEHOLDERS = ['{ime}', '{priimek}', '{ime_priimek}', '{email}', '{telefon}', '{site_name}', '{odjava}', '{prenos}'];

    /** Form keys get a row in `forms` (admin tabs) the first time they are used. */
    public static function ensureForm(string $key): void
    {
        Database::connection()->prepare('INSERT IGNORE INTO forms (form_key, name) VALUES (?, ?)')->execute([$key, $key]);
    }

    /** Display name from Admin → Forms (falls back to the key). */
    public static function formName(string $key): string
    {
        $q = Database::connection()->prepare('SELECT name FROM forms WHERE form_key = ?');
        $q->execute([$key]);
        return (string) ($q->fetchColumn() ?: $key);
    }

    public static function hasActive(string $form): bool
    {
        $q = Database::connection()->prepare('SELECT COUNT(*) FROM email_automations WHERE form_key = ? AND is_active = 1');
        $q->execute([$form]);
        return (int) $q->fetchColumn() > 0;
    }

    // ---- Steps --------------------------------------------------------------------

    /** @return list<array> steps of one automation in order */
    public static function steps(int $automationId): array
    {
        $q = Database::connection()->prepare('SELECT * FROM email_automation_steps WHERE automation_id = ? ORDER BY position, id');
        $q->execute([$automationId]);
        return $q->fetchAll();
    }

    /** @return list<string> */
    public static function stopForms(array $a): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) ($a['stop_on_forms'] ?? '')))));
    }

    /**
     * Check and normalise steps from the admin form, the API or a restore.
     * Input items: id?, delay_minutes, requires_marketing, subject, body, attachment_media_ids (comma list or array).
     * @return array{0: list<array>, 1: list<string> errors, 2: list<string> notes}
     */
    public static function normalizeSteps(array $steps): array
    {
        $out = $errors = $notes = [];
        if (!$steps) {
            $errors[] = 'A sequence needs at least one e-mail.';
        }
        if (count($steps) > self::MAX_STEPS) {
            $errors[] = 'A sequence can have at most ' . self::MAX_STEPS . ' e-mails.';
        }
        foreach (array_values($steps) as $i => $st) {
            $n = $i + 1;
            $ids = $st['attachment_media_ids'] ?? [];
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids)))));
            if (count($ids) > 5) {
                $errors[] = "E-mail {$n}: at most 5 files.";
            }
            foreach ($ids as $mid) {
                $m = MediaLibrary::find($mid);
                if (!$m || $m['kind'] !== 'document') {
                    $errors[] = "E-mail {$n}: file {$mid} is not a PDF in the media library.";
                }
            }
            $row = [
                'id' => (int) ($st['id'] ?? 0) ?: null,
                'position' => $n,
                'delay_minutes' => max(0, min(525600, (int) ($st['delay_minutes'] ?? 0))),
                'requires_marketing' => (int) !empty($st['requires_marketing']),
                'subject' => str_replace("\u{2014}", '-', mb_substr(trim((string) ($st['subject'] ?? '')), 0, 200)),
                'body' => str_replace(["\r\n", "\u{2014}"], ["\n", '-'], (string) ($st['body'] ?? '')),
                'attachment_media_ids' => implode(',', array_slice($ids, 0, 5)),
            ];
            if ($row['subject'] === '' || trim($row['body']) === '') {
                $errors[] = "E-mail {$n}: subject and message are required.";
            }
            if (($n > 1 || $row['delay_minutes'] > 0) && !$row['requires_marketing']) {
                // A later e-mail is a follow-up, i.e. marketing: it needs consent and an unsubscribe link.
                $row['requires_marketing'] = 1;
                $notes[] = "E-mail {$n} is a follow-up, so it only goes to people with marketing consent.";
            }
            $out[] = $row;
        }
        return [$out, $errors, array_values(array_unique($notes))];
    }

    /** Write normalised steps: update by id, insert new ones, remove steps that are no longer listed. */
    public static function saveSteps(int $automationId, array $steps): void
    {
        $db = Database::connection();
        $existing = array_map('intval', array_column(self::steps($automationId), 'id'));
        $keep = [];
        foreach ($steps as $st) {
            $vals = [$st['position'], $st['delay_minutes'], $st['requires_marketing'], $st['subject'], $st['body'], $st['attachment_media_ids']];
            if ($st['id'] && in_array((int) $st['id'], $existing, true)) {
                $db->prepare('UPDATE email_automation_steps SET position = ?, delay_minutes = ?, requires_marketing = ?, subject = ?, body = ?, attachment_media_ids = ? WHERE id = ?')
                   ->execute([...$vals, $st['id']]);
                $keep[] = (int) $st['id'];
            } else {
                $db->prepare('INSERT INTO email_automation_steps (automation_id, position, delay_minutes, requires_marketing, subject, body, attachment_media_ids) VALUES (?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$automationId, ...$vals]);
                $keep[] = (int) $db->lastInsertId();
            }
        }
        foreach (array_diff($existing, $keep) as $gone) {
            // Planned e-mails of a removed step are skipped (the step_id in the log becomes NULL).
            $db->prepare("UPDATE email_queue SET status = 'skipped', error = 'Step was removed from the sequence.' WHERE step_id = ? AND status = 'pending'")->execute([$gone]);
            $db->prepare('DELETE FROM email_automation_steps WHERE id = ?')->execute([$gone]);
        }
    }

    // ---- Queue ----------------------------------------------------------------------

    /** Plan the first e-mail of every active sequence for a new submission, and stop sequences this form ends. */
    public static function enqueue(int $submissionId, string $form, array $data): void
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $db = Database::connection();
        $db->prepare("UPDATE email_queue q JOIN email_automations a ON a.id = q.automation_id
                      SET q.status = 'skipped', q.error = ?
                      WHERE q.status = 'pending' AND q.to_email = ? AND FIND_IN_SET(?, a.stop_on_forms) AND q.submission_id <> ?")
           ->execute([mb_substr('Sequence stopped: the address sent the form "' . self::formName($form) . '".', 0, 500), $email, $form, $submissionId]);
        $list = $db->prepare('SELECT * FROM email_automations WHERE form_key = ? AND is_active = 1');
        $list->execute([$form]);
        foreach ($list->fetchAll() as $a) {
            $first = self::steps((int) $a['id'])[0] ?? null;
            if ($first) {
                self::plan($a, $first, $submissionId, $email, $data);
            }
        }
    }

    private static function plan(array $a, array $step, int $submissionId, string $email, array $data): void
    {
        $skip = $step['requires_marketing'] ? self::marketingBlock($email, $data) : null;
        Database::connection()->prepare('INSERT IGNORE INTO email_queue (automation_id, step_id, submission_id, to_email, send_after, status, error)
                                         VALUES (?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? MINUTE, ?, ?)')
            ->execute([$a['id'], $step['id'], $submissionId, $email, (int) $step['delay_minutes'], $skip ? 'skipped' : 'pending', $skip]);
    }

    /** After a step went out: plan the next one of the same sequence (its delay counts from now). */
    private static function planNext(array $q, array $data): void
    {
        $db = Database::connection();
        $n = $db->prepare('SELECT * FROM email_automation_steps WHERE automation_id = ? AND position > ? ORDER BY position, id LIMIT 1');
        $n->execute([$q['automation_id'], (int) $q['position']]);
        if ($next = $n->fetch()) {
            self::plan(['id' => $q['automation_id']], $next, (int) $q['submission_id'], (string) $q['to_email'], $data);
        }
    }

    /**
     * Send due e-mails. @return array{sent: int, failed: int, skipped: int}
     * $submissionId limits it to one submission (the immediate e-mails right after a form is sent).
     */
    public static function processDue(int $limit = 25, ?int $submissionId = null): array
    {
        $db = Database::connection();
        $sql = "SELECT q.*, st.position, st.subject, st.body, st.attachment_media_ids, st.requires_marketing, a.is_active, a.stop_on_forms,
                       s.data, s.created_at AS submitted_at
                FROM email_queue q JOIN email_automations a ON a.id = q.automation_id JOIN form_submissions s ON s.id = q.submission_id
                LEFT JOIN email_automation_steps st ON st.id = q.step_id
                WHERE q.status = 'pending' AND q.send_after <= UTC_TIMESTAMP()" . ($submissionId ? ' AND q.submission_id = ?' : '') . '
                ORDER BY q.send_after LIMIT ' . max(1, $limit);
        $due = $db->prepare($sql);
        $due->execute($submissionId ? [$submissionId] : []);
        $out = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($due->fetchAll() as $q) {
            // Claim the row so a parallel run (cron + admin page) cannot send it twice.
            $claim = $db->prepare("UPDATE email_queue SET attempts = attempts + 1, send_after = UTC_TIMESTAMP() + INTERVAL 10 MINUTE
                                   WHERE id = ? AND status = 'pending' AND attempts = ?");
            $claim->execute([$q['id'], $q['attempts']]);
            if ($claim->rowCount() !== 1) {
                continue;
            }
            $data = json_decode((string) $q['data'], true) ?: [];
            $skip = $q['position'] === null ? 'Step was removed from the sequence.'
                : (!$q['is_active'] ? 'Automation was switched off before sending.'
                : (self::stoppedBy($q) ?? ($q['requires_marketing'] ? self::marketingBlock($q['to_email'], $data) : null)));
            if ($skip) {
                $db->prepare("UPDATE email_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$skip, $q['id']]);
                $out['skipped']++;
                continue;
            }
            [$ok, $err] = self::send($q, $data);
            if ($ok) {
                $db->prepare("UPDATE email_queue SET status = 'sent', sent_at = UTC_TIMESTAMP(), error = NULL WHERE id = ?")->execute([$q['id']]);
                $out['sent']++;
                self::planNext($q, $data);
            } else {
                $final = (int) $q['attempts'] + 1 >= self::MAX_ATTEMPTS;
                $db->prepare('UPDATE email_queue SET status = ?, error = ?, send_after = UTC_TIMESTAMP() + INTERVAL ? MINUTE WHERE id = ?')
                   ->execute([$final ? 'failed' : 'pending', mb_substr($err . ($final ? ' (sequence stopped)' : ''), 0, 500), self::RETRY_MINUTES, $q['id']]);
                $out['failed']++;
            }
        }
        if ($submissionId && $out['sent']) {
            // Right after a form: the next e-mail may have no delay either (planned just now), send it in the same go.
            $more = self::processDue($limit, $submissionId);
            $out = ['sent' => $out['sent'] + $more['sent'], 'failed' => $out['failed'] + $more['failed'], 'skipped' => $out['skipped'] + $more['skipped']];
        }
        return $out;
    }

    /** Did the same address send one of the sequence's stop forms (after it started, or up to 90 days before)? */
    private static function stoppedBy(array $q): ?string
    {
        $forms = self::stopForms($q);
        if (!$forms) {
            return null;
        }
        $in = implode(',', array_fill(0, count($forms), '?'));
        $s = Database::connection()->prepare("SELECT form FROM form_submissions
            WHERE form IN ({$in}) AND id <> ? AND created_at >= ? - INTERVAL 90 DAY AND mail_status <> 'spam'
              AND LOWER(JSON_UNQUOTE(JSON_EXTRACT(data, '$.email'))) = ? LIMIT 1");
        $s->execute([...$forms, $q['submission_id'], $q['submitted_at'], strtolower((string) $q['to_email'])]);
        $f = $s->fetchColumn();
        return $f ? mb_substr('Sequence stopped: the address sent the form "' . self::formName((string) $f) . '".', 0, 500) : null;
    }

    /** Send one step (subject, body, attachment_media_ids, requires_marketing) to one address; also "Send test" in the admin. */
    public static function send(array $a, array $data, ?string $to = null): array
    {
        $to ??= (string) $a['to_email'];
        $marketing = (bool) $a['requires_marketing'];
        $links = self::downloadLinks((string) $a['attachment_media_ids']);
        $body = (string) $a['body'];
        if ($links !== '' && !str_contains($body, '{prenos}')) {
            $body .= "\n\nPrenos:\n{prenos}";
        }
        $body = str_replace('{prenos}', $links, $body);
        return Mailer::send([$to], self::render((string) $a['subject'], $data, $to, false),
            self::render($body, $data, $to, $marketing));
    }

    /** One line per file: "Name (PDF): https://…/file.pdf" (absolute URLs from the site_url setting). */
    public static function downloadLinks(string $ids): string
    {
        $site = rtrim((string) Settings::get('site_url'), '/');
        $lines = [];
        foreach (self::attachments($ids) as $m) {
            $name = trim((string) ($m['title'] ?? '')) ?: pathinfo((string) $m['original_name'], PATHINFO_FILENAME);
            $ext = strtoupper(pathinfo((string) $m['path'], PATHINFO_EXTENSION));
            $lines[] = "{$name} ({$ext}): {$site}{$m['path']}";
        }
        return implode("\n", $lines);
    }

    /** @return list<array> media rows that still exist on disk */
    public static function attachments(string $ids): array
    {
        $out = [];
        foreach (array_filter(array_map('intval', explode(',', $ids))) as $id) {
            $m = MediaLibrary::find($id);
            if ($m && is_file(BASE_PATH . '/public' . $m['path'])) {
                $out[] = $m;
            }
        }
        return $out;
    }

    public static function render(string $text, array $data, string $email, bool $marketing): string
    {
        $s = Settings::all();
        $first = trim((string) ($data['ime'] ?? ''));
        $last = trim((string) ($data['priimek'] ?? ''));
        $unsub = self::unsubscribeUrl($email);
        $out = strtr($text, [
            '{ime}' => $first, '{priimek}' => $last, '{ime_priimek}' => trim("{$first} {$last}"),
            '{email}' => $email, '{telefon}' => (string) ($data['telefon'] ?? ''),
            '{site_name}' => (string) $s['site_name'], '{odjava}' => $unsub,
        ]);
        if ($marketing && !str_contains($text, '{odjava}')) {
            $out .= "\n\n--\nOdjava od obveščanja: {$unsub}";
        }
        return $out;
    }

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

    /** Why a marketing e-mail may not go out, or null if it may. */
    private static function marketingBlock(string $email, array $data): ?string
    {
        if (($data['obvescanje'] ?? '') !== 'da') {
            return 'No marketing consent ("obveščanje" not ticked).';
        }
        $q = Database::connection()->prepare('SELECT COUNT(*) FROM email_unsubscribes WHERE email = ?');
        $q->execute([strtolower(trim($email))]);
        return (int) $q->fetchColumn() > 0 ? 'Address has unsubscribed.' : null;
    }
}
