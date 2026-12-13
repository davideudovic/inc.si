<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Forms;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Settings;

/**
 * Admin → Forms: Submissions (every sign-up from the public forms, detail, CSV export), Forms (how each form is built,
 * where it is used, central lead system, thank-you e-mail; the newsletter form markup) and Settings.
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
        $db = Database::connection();
        [$where, $args] = $this->filters();
        $total = $db->prepare("SELECT COUNT(*) FROM form_submissions s WHERE {$where}");
        $total->execute($args);
        $count = (int) $total->fetchColumn();
        $page = max(1, (int) $this->input('page', '1'));
        $rows = $db->prepare(
            "SELECT s.*, f.name AS form_name FROM form_submissions s LEFT JOIN forms f ON f.form_key = s.form
             WHERE {$where} ORDER BY s.created_at DESC, s.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)
        );
        $rows->execute($args);
        $this->render('forms/index', [
            'title' => 'Forms',
            'subActive' => 'list',
            'types' => Forms::all(),
            'rows' => array_map(self::labelRow(...), $rows->fetchAll()),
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
        $row = self::labelRow($s->fetch() ?: $this->redirect('forms/', null, 'Submission not found.'));
        $data = json_decode((string) $row['data'], true) ?: [];
        $u = $db->prepare('SELECT created_at FROM email_unsubscribes WHERE email = ?');
        $u->execute([strtolower((string) ($data['email'] ?? ''))]);
        $this->render('forms/show', [
            'title' => 'Submission #' . $id,
            'subActive' => 'list',
            'row' => $row,
            'fields' => $data,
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
        $rows = array_map(self::labelRow(...), $rows->fetchAll());
        $cols = $this->columns($form, $rows);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="vpisi-' . ($form ?: 'vsi') . '-' . gmdate('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8
        fputcsv($out, array_merge(['Datum', 'Obrazec'], array_values($cols), ['Stran']), ';', '"', '');
        foreach ($rows as $r) {
            $d = json_decode((string) $r['data'], true) ?: [];
            $line = [\App\Core\Format::date($r['created_at'], true), $r['form_name']];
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

    // ------------------------------------------------------------------ forms

    /** Forms → Forms: every form with its fields, where it is used and what happens after a submission. */
    public function forms(): void
    {
        $items = [];
        foreach (Forms::all() as $f) {
            $html = Forms::markup($f['form_key']);
            $items[] = $f + ['used_on' => Forms::usedOn($f['form_key']), 'structure' => $html ? Forms::structure($html) : null];
        }
        $this->render('forms/forms', ['title' => 'Forms', 'subActive' => 'forms', 'items' => $items, 'webhookOn' => \App\Cms\LeadWebhook::url() !== '']);
    }

    public function editForm(int $id): void
    {
        $f = $this->formById($id);
        $key = (string) $f['form_key'];
        $html = Forms::markup($key);
        $this->render('forms/form', [
            'title' => Forms::label((string) $f['name']), 'subActive' => 'forms', 'f' => $f, 'flow' => Forms::flow($f),
            'options' => json_decode((string) $f['options'], true) ?: ['show_footer' => '1', 'hide_paths' => ''],
            'usedOn' => Forms::usedOn($key),
            'structure' => $html ? Forms::structure($html) : null,
            'webhookOn' => \App\Cms\LeadWebhook::url() !== '',
        ]);
    }

    public function saveForm(int $id): void
    {
        $this->requireCsrf();
        $f = $this->formById($id);
        $key = (string) $f['form_key'];
        $name = mb_substr(Forms::bare($this->input('name')), 0, 120); // stored without "inc.si-", which is always added
        $flow = in_array($this->input('flow'), [Forms::FLOW_MAKE, Forms::FLOW_EMAIL, Forms::FLOW_NONE], true) ? $this->input('flow') : Forms::FLOW_NONE;
        $subject = mb_substr($this->input('thankyou_subject'), 0, 200);
        $body = trim((string) ($_POST['thankyou_body'] ?? ''));
        $thanks = $flow === Forms::FLOW_EMAIL;
        $e = [];
        if ($name === '') $e[] = 'Name is required.';
        if ($thanks && ($subject === '' || $body === '')) $e[] = 'The thank-you e-mail needs a subject and a text.';
        $markup = $f['markup'];
        $options = $f['options'];
        if ($key === Forms::NEWSLETTER) {
            $markup = trim((string) ($_POST['markup'] ?? ''));
            if (!preg_match('#<form\b[^>]*action="/obrazec"[^>]*data-form="newsletter"#i', $markup) && !preg_match('#<form\b[^>]*data-form="newsletter"[^>]*action="/obrazec"#i', $markup)) {
                $e[] = 'The newsletter markup must keep <form action="/obrazec" data-form="newsletter">.';
            }
            if (!str_contains($markup, 'name="email"') || !str_contains($markup, 'name="consent"')) $e[] = 'The newsletter form needs an email field and the consent checkbox.';
            $options = json_encode(['show_footer' => isset($_POST['show_footer']) ? '1' : '0', 'hide_paths' => trim((string) ($_POST['hide_paths'] ?? ''))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($e) {
            $this->redirect("forms/forms/{$id}/", null, implode(' ', $e));
        }
        Database::connection()->prepare('UPDATE forms SET name = ?, lead_system = ?, thankyou_enabled = ?, thankyou_subject = ?, thankyou_body = ?, markup = ?, options = ?, updated_at = UTC_TIMESTAMP() WHERE form_key = ?')
            ->execute([$name, $flow === Forms::FLOW_MAKE ? 1 : 0, $thanks ? 1 : 0, $subject, $body, $markup, $options, $key]);
        if ($this->input('test') === '1') {
            $r = Forms::sendThankYou($key, ['ime' => 'Ana', 'priimek' => 'Novak', 'email' => $this->user['email']], $this->user['email']);
            $this->redirect("forms/forms/{$id}/", $r && $r[0] ? "Saved. Test e-mail sent to {$this->user['email']}." : null,
                $r === null ? 'Saved. A test is only sent when the form uses the thank-you e-mail from this site.' : ($r[0] ? null : "Saved, but the test failed: {$r[1]}"));
        }
        $this->redirect("forms/forms/{$id}/", 'Form saved.');
    }

    /** Submission row with the form's display name ("inc.si-..."). */
    private static function labelRow(array $r): array
    {
        $r['form_name'] = Forms::label((string) ($r['form_name'] ?: $r['form']));
        return $r;
    }

    private function formById(int $id): array
    {
        $q = Database::connection()->prepare('SELECT * FROM forms WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch() ?: $this->redirect('forms/forms/', null, 'Form not found.');
    }

    // ------------------------------------------------------------------ settings

    /** Forms → Settings: recipients, thank-you page, retention, central lead system URL. */
    public function settings(): void
    {
        $this->render('forms/settings', [
            'title' => 'Form settings', 'subActive' => 'settings', 's' => Settings::all(),
            'pages' => Database::connection()->query(
                "SELECT c.id, c.title, c.path FROM content c JOIN categories cat ON cat.id = c.category_id
                 WHERE c.status = 'published' ORDER BY cat.sort_order, c.title")->fetchAll(),
        ]);
    }

    public function saveSettings(): void
    {
        $this->requireCsrf();
        $v = [];
        foreach (['form_recipients', 'form_success_content_id', 'form_retention_days', 'lead_webhook_url'] as $k) {
            $v[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        $e = [];
        $list = Mailer::parseList($v['form_recipients']);
        if (!$list) $e[] = 'Add at least one valid form recipient.';
        $v['form_recipients'] = implode(', ', $list);
        $v['form_success_content_id'] = $v['form_success_content_id'] === '' ? '' : (string) (int) $v['form_success_content_id'];
        $v['form_retention_days'] = (string) max(30, min(3650, (int) $v['form_retention_days']));
        if ($v['lead_webhook_url'] !== '' && !preg_match('#^https://[^\s/]+/\S*$#', $v['lead_webhook_url'])) $e[] = 'Central lead system: the webhook URL must start with https://.';
        if ($e) {
            $this->redirect('forms/settings/', null, implode(' ', $e));
        }
        Settings::save($v);
        $this->redirect('forms/settings/', 'Settings saved.');
    }

    // ------------------------------------------------------------------ helpers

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
                $cols[$k] ??= ['consent' => 'Soglasje', 'gdpr_text' => 'gdpr_text', 'obvescanje' => 'Obveščanje', 'marketing_consent_text' => 'marketing_consent_text'][$k] ?? mb_convert_case(str_replace(['_', '-'], ' ', $k), MB_CASE_TITLE);
            }
        }
        return $cols;
    }
}
