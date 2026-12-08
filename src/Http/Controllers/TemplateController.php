<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\MediaLibrary;
use App\Core\Database;
use App\Core\Slug;

/** Reusable site parts: Header, Menu, Footer, Cookie notice (system) + custom blocks. */
final class TemplateController extends AdminController
{
    public const SECTION = 'templates';

    /** Extra structured fields per system template. */
    public const FIELDS = [
        'header' => ['logo_media_id', 'sticky', 'phone', 'cta_label', 'cta_url'],
        'menu' => [],
        'footer' => [],
        'newsletter' => ['show_footer', 'hide_paths'],
        'cookie-notice' => ['accept_label', 'reject_label', 'settings_label', 'save_label', 'policy_label', 'policy_content_id', 'position', 'blocks_analytics', 'analytics_text', 'marketing_text'],
    ];

    public function index(): void
    {
        $rows = Database::connection()->query('SELECT * FROM templates ORDER BY is_system DESC, name')->fetchAll();
        $this->render('templates/index', ['title' => 'Templates', 'subActive' => 'templates', 'items' => $rows]);
    }

    public function create(): void
    {
        $this->form(['id' => null, 'name' => '', 'tkey' => '', 'body' => '', 'data' => '{}', 'is_active' => 1, 'is_system' => 0]);
    }

    public function edit(int $id): void
    {
        $s = Database::connection()->prepare('SELECT * FROM templates WHERE id = ?');
        $s->execute([$id]);
        $this->form($s->fetch() ?: $this->redirect('templates/', null, 'Template not found.'));
    }

    private function form(array $t): void
    {
        $data = json_decode((string) $t['data'], true) ?: [];
        $pages = Database::connection()->query("SELECT id, title FROM content WHERE status = 'published' ORDER BY title")->fetchAll();
        $this->render('templates/form', [
            'title' => $t['id'] ? $t['name'] : 'New template',
            'subActive' => 'templates',
            'item' => $t,
            'tdata' => $data,
            'pages' => $pages,
            'logo' => !empty($data['logo_media_id']) ? MediaLibrary::find((int) $data['logo_media_id']) : null,
            'menuId' => (int) Database::connection()->query("SELECT id FROM templates WHERE tkey = 'menu'")->fetchColumn(),
        ]);
    }

    public function save(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        $existing = null;
        if ($id) {
            $s = $db->prepare('SELECT * FROM templates WHERE id = ?');
            $s->execute([$id]);
            $existing = $s->fetch() ?: $this->redirect('templates/', null, 'Template not found.');
        }
        $name = mb_substr($this->input('name'), 0, 120);
        if ($name === '') {
            $this->redirect($id ? "templates/{$id}/edit/" : 'templates/new/', null, 'Name is required.');
        }

        $data = [];
        foreach (self::FIELDS[$existing['tkey'] ?? ''] ?? [] as $f) {
            $data[$f] = $this->input($f);
        }
        $active = isset($_POST['is_active']) ? 1 : 0;
        $body = (string) ($_POST['body'] ?? '');
        $removed = [];
        if ($this->user['role'] !== 'admin') {
            [$body, $removed] = \App\Cms\HtmlGuard::clean($body); // only administrators may add executable code
        }

        if ($existing) {
            $db->prepare('UPDATE templates SET name = ?, body = ?, data = ?, is_active = ?, updated_by = ? WHERE id = ?')
               ->execute([$name, $body, json_encode($data, JSON_UNESCAPED_UNICODE), $active, $this->user['id'], $id]);
        } else {
            $key = Slug::make($this->input('tkey') ?: $name) ?: 'block';
            $check = $db->prepare('SELECT COUNT(*) FROM templates WHERE tkey = ?');
            for ($base = $key, $i = 2; $check->execute([$key]) && $check->fetchColumn() > 0; $i++) {
                $key = "{$base}-{$i}";
            }
            $db->prepare('INSERT INTO templates (name, tkey, body, data, is_active, updated_by) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$name, $key, $body, '{}', $active, $this->user['id']]);
            $id = (int) $db->lastInsertId();
        }
        $this->redirect("templates/{$id}/edit/", 'Template saved.', $removed
            ? 'Removed executable code (only administrators may add it): ' . implode(', ', $removed) . '.' : null);
    }

    public function delete(int $id): void
    {
        $this->requireCsrf();
        $s = Database::connection()->prepare('DELETE FROM templates WHERE id = ? AND is_system = 0');
        $s->execute([$id]);
        $s->rowCount()
            ? $this->redirect('templates/', 'Template deleted.')
            : $this->redirect('templates/', null, 'Built-in templates cannot be deleted - deactivate them instead.');
    }
}
