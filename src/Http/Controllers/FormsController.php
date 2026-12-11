<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Automations;
use App\Core\Database;
use App\Core\Settings;

/**
 * Admin → Forms: every sign-up from the public forms, split by form type (posvet, e-novice, e-books …),
 * with detail, CSV export and the automated e-mails (Automations) that follow a submission.
 * Personal data → admins only.
 */
final class FormsController extends AdminController
{
    public const SECTION = 'forms';
    protected ?string $requiredRole = 'admin';
    private const PER_PAGE = 50;

    // ------------------------------------------------------------------ submissions

    public function index(): void
    {
        Automations::processDue(25); // fallback when cron is not running
        $db = Database::connection();
        [$where, $args] = $this->filters();
        $total = $db->prepare("SELECT COUNT(*) FROM form_submissions s WHERE {$where}");
        $total->execute($args);
        $count = (int) $total->fetchColumn();
        $page = max(1, (int) $this->input('page', '1'));
        $rows = $db->prepare(
            "SELECT s.*, f.name AS form_name,
                    (SELECT GROUP_CONCAT(q.status) FROM email_queue q WHERE q.submission_id = s.id) AS mails
             FROM form_submissions s LEFT JOIN forms f ON f.form_key = s.form
             WHERE {$where} ORDER BY s.created_at DESC, s.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)
        );
        $rows->execute($args);

        $this->render('forms/index', [
            'title' => 'Forms',
            'subActive' => 'list',
            'types' => $this->types(),
            'rows' => $rows->fetchAll(),
            'total' => $count,
            'page' => $page,
            'pages' => (int) ceil($count / self::PER_PAGE),
            'filters' => ['form' => $this->input('form'), 'q' => $this->input('q'), 'from' => $this->input('from'), 'to' => $this->input('to'), 'spam' => $this->input('spam')],
            'columns' => $this->columns($this->input('form')),
        ]);
    }

    public function show(int $id): void
    {
        $db = Database::connection();
        $s = $db->prepare('SELECT s.*, f.name AS form_name FROM form_submissions s LEFT JOIN forms f ON f.form_key = s.form WHERE s.id = ?');
        $s->execute([$id]);
        $row = $s->fetch() ?: $this->redirect('forms/', null, 'Submission not found.');
        $q = $db->prepare('SELECT q.*, a.name AS automation, st.position, st.subject FROM email_queue q JOIN email_automations a ON a.id = q.automation_id
                            LEFT JOIN email_automation_steps st ON st.id = q.step_id WHERE q.submission_id = ? ORDER BY q.send_after, q.id');
        $q->execute([$id]);
        $u = $db->prepare('SELECT created_at FROM email_unsubscribes WHERE email = ?');
        $data = json_decode((string) $row['data'], true) ?: [];
        $u->execute([strtolower((string) ($data['email'] ?? ''))]);
        $this->render('forms/show', [
            'title' => 'Submission #' . $id,
            'subActive' => 'list',
            'row' => $row,
            'fields' => $data,
            'queue' => $q->fetchAll(),
            'unsubscribed' => $u->fetchColumn() ?: null,
        ]);
    }

    public function export(): void
    {
        [$where, $args] = $this->filters();
        $form = $this->input('form');
        $db = Database::connection();
        $rows = $db->prepare("SELECT s.*, f.name AS form_name FROM form_submissions s LEFT JOIN forms f ON f.form_key = s.form WHERE {$where} ORDER BY s.created_at DESC");
        $rows->execute($args);
        $rows = $rows->fetchAll();
        $cols = $this->columns($form, $rows);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="vpisi-' . ($form ?: 'vsi') . '-' . gmdate('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8
        fputcsv($out, array_merge(['Datum', 'Obrazec'], array_values($cols), ['Stran']), ';', '"', '');
        foreach ($rows as $r) {
            $d = json_decode((string) $r['data'], true) ?: [];
            $line = [\App\Core\Format::date($r['created_at'], true), $r['form_name'] ?: $r['form']];
            foreach (array_keys($cols) as $k) {
                $line[] = $d[$k] ?? '';
            }
            $line[] = $r['page'];
            fputcsv($out, $line, ';', '"', '');
        }
        exit;
    }

    public function bulk(): void
    {
        $this->requireCsrf();
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        if ($ids && $this->input('action') === 'delete') {
            $in = implode(',', array_fill(0, count($ids), '?'));
            Database::connection()->prepare("DELETE FROM form_submissions WHERE id IN ({$in})")->execute($ids);
            $this->redirect('forms/?' . http_build_query(['form' => $this->input('form')]), count($ids) . ' submission(s) deleted.');
        }
        $this->redirect('forms/?' . http_build_query(['form' => $this->input('form')]), null, 'Select submissions and an action.');
    }

    public function delete(int $id): void
    {
        $this->requireCsrf();
        Database::connection()->prepare('DELETE FROM form_submissions WHERE id = ?')->execute([$id]);
        $this->redirect('forms/', 'Submission deleted.');
    }

    public function saveType(): void
    {
        $this->requireCsrf();
        $key = $this->input('form_key');
        $name = mb_substr($this->input('name'), 0, 120);
        if ($key !== '' && $name !== '') {
            Database::connection()->prepare('UPDATE forms SET name = ? WHERE form_key = ?')->execute([$name, $key]);
        }
        $this->redirect('forms/?form=' . rawurlencode($key), 'Form name saved.');
    }

    public function retry(int $queueId): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $q = $db->prepare('SELECT submission_id FROM email_queue WHERE id = ?');
        $q->execute([$queueId]);
        $sid = (int) $q->fetchColumn();
        $db->prepare("UPDATE email_queue SET status = 'pending', attempts = 0, error = NULL, send_after = UTC_TIMESTAMP() WHERE id = ?")->execute([$queueId]);
        $r = Automations::processDue(5, $sid);
        $this->redirect("forms/{$sid}/", $r['sent'] ? 'E-mail sent.' : null, $r['sent'] ? null : 'Not sent - see the error in the e-mail log.');
    }

    // ------------------------------------------------------------------ automations

    public function automations(): void
    {
        Automations::processDue(25);
        $db = Database::connection();
        $list = $db->query(
            "SELECT a.*, f.name AS form_name,
                    (SELECT GROUP_CONCAT(st.delay_minutes ORDER BY st.position, st.id) FROM email_automation_steps st WHERE st.automation_id = a.id) AS delays,
                    (SELECT st.subject FROM email_automation_steps st WHERE st.automation_id = a.id ORDER BY st.position, st.id LIMIT 1) AS first_subject,
                    SUM(q.status = 'sent') sent, SUM(q.status = 'pending') pending, SUM(q.status = 'failed') failed, SUM(q.status = 'skipped') skipped
             FROM email_automations a LEFT JOIN forms f ON f.form_key = a.form_key LEFT JOIN email_queue q ON q.automation_id = a.id
             GROUP BY a.id ORDER BY f.name, a.name"
        )->fetchAll();
        $this->render('forms/automations', [
            'title' => 'E-mail automations',
            'subActive' => 'automations',
            'list' => $list,
            'forms' => array_column($this->types(), 'name', 'form_key'),
            'cronLast' => Settings::get('cron_last_run'),
            'unsubscribes' => (int) $db->query('SELECT COUNT(*) FROM email_unsubscribes')->fetchColumn(),
        ]);
    }

    public function createAutomation(): void
    {
        $this->automationForm(['id' => null, 'name' => '', 'form_key' => $this->input('form'), 'is_active' => 1, 'stop_on_forms' => 'posvet'], [
            ['id' => null, 'delay_minutes' => 0, 'requires_marketing' => 0, 'subject' => '', 'body' => "Pozdravljeni, {ime}!\n\n\n\nLep pozdrav,\nekipa Inc.si", 'attachment_media_ids' => ''],
        ]);
    }

    public function editAutomation(int $id): void
    {
        $a = $this->findAutomation($id);
        $steps = Automations::steps($id);
        if ($this->input('add') === '1' && count($steps) < Automations::MAX_STEPS) {
            // New e-mail at the end of the sequence; it is stored when the form is saved.
            $steps[] = ['id' => null, 'delay_minutes' => 3 * 1440, 'requires_marketing' => 1, 'subject' => '', 'attachment_media_ids' => '',
                        'body' => "Pozdravljeni, {ime}!\n\n\n\nLep pozdrav,\nekipa Inc.si\n\nOdjava od obveščanja: {odjava}"];
        }
        $this->automationForm($a, $steps);
    }

    private function findAutomation(int $id): array
    {
        $s = Database::connection()->prepare('SELECT * FROM email_automations WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: $this->redirect('forms/automations/', null, 'Automation not found.');
    }

    private function automationForm(array $a, array $steps): void
    {
        $docs = Database::connection()->query("SELECT id, original_name, title, path, kind, size FROM media WHERE kind = 'document' ORDER BY created_at DESC LIMIT 300")->fetchAll();
        $stats = [];
        if ($a['id']) {
            $q = Database::connection()->prepare("SELECT step_id, SUM(status = 'sent') sent, SUM(status = 'pending') pending, SUM(status = 'skipped') skipped, SUM(status = 'failed') failed
                                                  FROM email_queue WHERE automation_id = ? AND step_id IS NOT NULL GROUP BY step_id");
            $q->execute([$a['id']]);
            foreach ($q->fetchAll() as $r) {
                $stats[(int) $r['step_id']] = $r;
            }
        }
        $this->render('forms/automation-form', [
            'title' => $a['id'] ? 'Edit automation' : 'New automation',
            'subActive' => 'automations',
            'a' => $a,
            'steps' => $steps,
            'stats' => $stats,
            'types' => $this->types(),
            'media' => $docs,
        ]);
    }

    /**
     * Saves the automation and all its e-mails in one go. The button that was pressed (op) can also
     * move an e-mail up, remove one, add one, or send a test of one, after the save.
     */
    public function saveAutomation(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        [$op, $arg] = array_pad(explode(':', $this->input('op') ?: 'save', 2), 2, '');
        $arg = (int) $arg;
        $unit = fn(string $u) => ['minutes' => 1, 'hours' => 60, 'days' => 1440][$u] ?? 1;
        $steps = [];
        foreach (array_values((array) ($_POST['steps'] ?? [])) as $st) {
            $steps[] = [
                'id' => (int) ($st['id'] ?? 0) ?: null,
                'delay_minutes' => (int) ($st['delay_value'] ?? 0) * $unit((string) ($st['delay_unit'] ?? 'minutes')),
                'requires_marketing' => !empty($st['requires_marketing']),
                'subject' => (string) ($st['subject'] ?? ''),
                'body' => (string) ($st['body'] ?? ''),
                'attachment_media_ids' => (array) ($st['files'] ?? []),
            ];
        }
        if ($op === 'remove' && isset($steps[$arg]) && count($steps) > 1) {
            array_splice($steps, $arg, 1);
        }
        if ($op === 'up' && $arg > 0 && isset($steps[$arg])) {
            [$steps[$arg - 1], $steps[$arg]] = [$steps[$arg], $steps[$arg - 1]];
        }
        $stop = array_values(array_filter((array) ($_POST['stop_on_forms'] ?? []), fn($k) => is_string($k) && $k !== '' && $k !== $this->input('form_key')));
        $f = [
            'name' => str_replace("\u{2014}", '-', mb_substr($this->input('name'), 0, 120)),
            'form_key' => $this->input('form_key'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'stop_on_forms' => mb_substr(implode(',', $stop), 0, 255),
        ];
        $back = $id ? "forms/automations/{$id}/edit/" : 'forms/automations/new/';
        [$steps, $errors, $notes] = Automations::normalizeSteps($steps);
        if ($f['name'] === '') {
            array_unshift($errors, 'Name is required.');
        }
        $exists = $db->prepare('SELECT COUNT(*) FROM forms WHERE form_key = ?');
        $exists->execute([$f['form_key']]);
        if (!$exists->fetchColumn()) {
            array_unshift($errors, 'Choose the form that starts the sequence.');
        }
        if ($errors) {
            $this->redirect($back, null, implode(' ', array_unique($errors)));
        }
        if ($id) {
            $db->prepare('UPDATE email_automations SET name = ?, form_key = ?, is_active = ?, stop_on_forms = ? WHERE id = ?')->execute([...array_values($f), $id]);
        } else {
            $db->prepare('INSERT INTO email_automations (name, form_key, is_active, stop_on_forms) VALUES (?, ?, ?, ?)')->execute(array_values($f));
            $id = (int) $db->lastInsertId();
        }
        Automations::saveSteps($id, $steps);
        $note = $notes ? ' ' . implode(' ', $notes) : '';
        if ($op === 'add') {
            $this->redirect("forms/automations/{$id}/edit/?add=1#step-" . (count($steps) + 1), 'Saved. Fill in the new e-mail and save again.' . $note);
        }
        if ($op === 'test') {
            $this->sendTest($id, $arg);
        }
        $this->redirect("forms/automations/{$id}/edit/", 'Automation saved. It applies to new submissions from now on; people already in the sequence get the changed e-mails that are still ahead of them.' . $note);
    }

    public function deleteAutomation(int $id): void
    {
        $this->requireCsrf();
        Database::connection()->prepare('DELETE FROM email_automations WHERE id = ?')->execute([$id]);
        $this->redirect('forms/automations/', 'Automation deleted (its e-mails and send log too).');
    }

    /** Sends e-mail number $index (0-based) of the saved sequence to the signed-in admin with sample data. */
    private function sendTest(int $id, int $index): never
    {
        $step = Automations::steps($id)[$index] ?? null;
        $to = (string) ($this->user['email'] ?? '');
        if (!$step || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->redirect("forms/automations/{$id}/edit/", null, $step ? 'Your account has no e-mail address (My account).' : 'E-mail not found.');
        }
        [$ok, $err] = Automations::send($step, ['ime' => 'Ana', 'priimek' => 'Novak', 'email' => $to, 'telefon' => '041 123 456', 'obvescanje' => 'da'], $to);
        $n = $index + 1;
        $this->redirect("forms/automations/{$id}/edit/#step-{$n}", $ok ? "Saved. Test of e-mail {$n} sent to {$to}." : null, $ok ? null : "Saved, but the test failed: {$err}");
    }

    public function runQueue(): void
    {
        $this->requireCsrf();
        $r = Automations::processDue(100);
        $this->redirect('forms/automations/', "Queue processed: {$r['sent']} sent, {$r['failed']} failed, {$r['skipped']} skipped.");
    }

    // ------------------------------------------------------------------ helpers

    /** @return list<array{form_key: string, name: string, total: int, last: ?string}> */
/** Forms > Settings: recipients, thank-you page, confirmation e-mail, retention, central lead system. */
    public function settings(): void
    {
        $this->render('forms/settings', [
            'title' => 'Form settings', 'subActive' => 'settings', 's' => \App\Core\Settings::all(),
            'pages' => \App\Core\Database::connection()->query(
                "SELECT c.id, c.title, c.path FROM content c JOIN categories cat ON cat.id = c.category_id
                 WHERE c.status = 'published' ORDER BY cat.sort_order, c.title")->fetchAll(),
        ]);
    }

    public function saveSettings(): void
    {
        $this->requireCsrf();
        $v = [];
        foreach (['form_recipients', 'form_success_content_id', 'form_confirmation_text', 'form_retention_days', 'lead_webhook_url', 'lead_webhook_forms'] as $k) {
            $v[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        $v['form_send_confirmation'] = isset($_POST['form_send_confirmation']) ? '1' : '0';
        $e = [];
        $list = \App\Core\Mailer::parseList($v['form_recipients']);
        if (!$list) $e[] = 'Add at least one valid form recipient.';
        $v['form_recipients'] = implode(', ', $list);
        $v['form_success_content_id'] = $v['form_success_content_id'] === '' ? '' : (string) (int) $v['form_success_content_id'];
        $v['form_retention_days'] = (string) max(30, min(3650, (int) $v['form_retention_days']));
        if ($v['lead_webhook_url'] !== '' && !preg_match('#^https://[^\s/]+/\S*$#', $v['lead_webhook_url'])) $e[] = 'Central lead system: the webhook URL must start with https://.';
        $v['lead_webhook_forms'] = implode(', ', array_unique(array_filter(array_map(fn($f) => preg_replace('/[^\w-]/', '', $f), preg_split('/[,\s]+/', $v['lead_webhook_forms']) ?: []))));
        if ($e) {
            $this->redirect('forms/settings/', null, implode(' ', $e));
        }
        \App\Core\Settings::save($v);
        $this->redirect('forms/settings/', 'Settings saved.');
    }

        private function types(): array
    {
        return Database::connection()->query(
            "SELECT f.form_key, f.name, COUNT(s.id) total, MAX(s.created_at) last
             FROM forms f LEFT JOIN form_submissions s ON s.form = f.form_key AND s.mail_status <> 'spam'
             GROUP BY f.id ORDER BY total DESC, f.name"
        )->fetchAll();
    }

    /** @return array{0: string, 1: list<mixed>} */
    private function filters(): array
    {
        $w = [];
        $a = [];
        if (($form = $this->input('form')) !== '') {
            $w[] = 's.form = ?';
            $a[] = $form;
        }
        $w[] = $this->input('spam') === '1' ? "s.mail_status = 'spam'" : "s.mail_status <> 'spam'";
        if (($q = $this->input('q')) !== '') {
            $w[] = 's.data LIKE ?';
            $a[] = '%' . addcslashes($q, '%_\\') . '%';
        }
        foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
            $d = $this->input($k);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                $w[] = "s.created_at {$op} ?";
                $a[] = $k === 'to' ? date('Y-m-d', strtotime($d . ' +1 day')) : $d;
            }
        }
        return [implode(' AND ', $w), $a];
    }

    /**
     * Table/CSV columns: the usual contact fields first, then any other field the form uses.
     * @return array<string, string> data key => label
     */
    private function columns(string $form, ?array $rows = null): array
    {
        $cols = ['ime' => 'Ime', 'priimek' => 'Priimek', 'email' => 'E-pošta', 'telefon' => 'Telefon'];
        if ($rows === null) {
            return $cols + ['obvescanje' => 'Obveščanje'];
        }
        foreach ($rows as $r) {
            foreach (array_keys(json_decode((string) $r['data'], true) ?: []) as $k) {
                $cols[$k] ??= mb_convert_case(str_replace(['_', '-'], ' ', $k), MB_CASE_TITLE);
            }
        }
        return $cols;
    }
}
