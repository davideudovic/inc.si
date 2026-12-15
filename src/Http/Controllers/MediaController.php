<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\MediaLibrary;
use App\Core\Database;

final class MediaController extends AdminController
{
    public const SECTION = 'media';
    private const PER_PAGE = 48;

    /** Uses outside content (mirrors MediaLibrary::usage): templates (body path or logo_media_id) + SEO settings. */
    private const OTHER_USES = "((SELECT COUNT(*) FROM templates t WHERE t.body LIKE CONCAT('%', m.path, '%')
                                    OR JSON_UNQUOTE(JSON_EXTRACT(t.data, '$.logo_media_id')) = CAST(m.id AS CHAR))
                               + (SELECT COUNT(*) FROM settings st WHERE st.name IN ('default_og_media_id', 'org_logo_media_id')
                                    AND st.value = CAST(m.id AS CHAR)))";

    public function index(): void
    {
        [$w, $args] = $this->filters();
        $db = Database::connection();
        $c = $db->prepare("SELECT COUNT(*) FROM media m WHERE {$w}");
        $c->execute($args);
        $total = (int) $c->fetchColumn();
        $page = max(1, (int) $this->input('page', '1'));
        $off = ($page - 1) * self::PER_PAGE;

        $s = $db->prepare(
            "SELECT m.*, (SELECT COUNT(DISTINCT content_id) FROM media_usage u WHERE u.media_id = m.id)
                    + " . self::OTHER_USES . " AS uses
             FROM media m WHERE {$w} ORDER BY m.created_at DESC, m.id DESC LIMIT " . self::PER_PAGE . " OFFSET {$off}"
        );
        $s->execute($args);
        $stats = $db->query(
            "SELECT COUNT(*) total, SUM(kind='image') images, SUM(kind='video') videos,
                    SUM(kind='image' AND alt='') missing_alt, COALESCE(SUM(size),0) bytes FROM media"
        )->fetch();

        $this->render('media/index', [
            'title' => 'Media', 'items' => $s->fetchAll(), 'stats' => $stats,
            'filters' => ['kind' => $this->input('kind'), 'show' => $this->input('show'), 'q' => $this->input('q'), 'category' => $this->input('category')],
            'categories' => MediaLibrary::categories(),
            'uncategorized' => (int) $db->query('SELECT COUNT(*) FROM media WHERE category_id IS NULL')->fetchColumn(),
            'page' => $page, 'pages' => (int) ceil($total / self::PER_PAGE),
            'allowed' => implode(',', array_map(fn($e) => ".{$e}", array_keys(MediaLibrary::ALLOWED))),
        ]);
    }

    private function filters(): array
    {
        $w = ['1=1'];
        $a = [];
        if (in_array($k = $this->input('kind'), ['image', 'video', 'document'], true)) { $w[] = 'm.kind = ?'; $a[] = $k; }
        if ($this->input('show') === 'missing-alt') { $w[] = "m.kind = 'image' AND m.alt = ''"; }
        if ($this->input('show') === 'unused') { $w[] = 'NOT EXISTS (SELECT 1 FROM media_usage u WHERE u.media_id = m.id) AND ' . self::OTHER_USES . ' = 0'; }
        $cat = $this->input('category');
        if ($cat === 'none') { $w[] = 'm.category_id IS NULL'; }
        elseif ((int) $cat) { $w[] = 'm.category_id = ?'; $a[] = (int) $cat; }
        if ($q = $this->input('q')) { $w[] = '(m.original_name LIKE ? OR m.alt LIKE ? OR m.path LIKE ?)'; array_push($a, "%{$q}%", "%{$q}%", "%{$q}%"); }
        return [implode(' AND ', $w), $a];
    }

    public function show(int $id): void
    {
        $m = MediaLibrary::find($id) ?? $this->redirect('media/', null, 'File not found.');
        $this->render('media/show', ['title' => $m['original_name'], 'm' => $m, 'usage' => MediaLibrary::usage($id), 'categories' => MediaLibrary::categories()]);
    }

    /** Accepts files[]; responds JSON for XHR (editor/picker), otherwise redirects. */
    public function upload(): void
    {
        $this->requireCsrf();
        $files = $_FILES['files'] ?? null;
        $uploaded = [];
        $errors = [];
        if ($files && is_array($files['name'])) {
            foreach (array_keys($files['name']) as $i) {
                $one = ['name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'size' => $files['size'][$i], 'error' => $files['error'][$i]];
                [$id, $err] = MediaLibrary::upload($one, (int) $this->user['id'], (int) $this->input('category_id') ?: null);
                if ($id) {
                    $uploaded[] = MediaLibrary::find($id);
                } else {
                    $errors[] = $err;
                }
            }
        } elseif (empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors[] = 'Upload too large for the server limit.';
        }
        if ($this->wantsJson()) {
            $this->json(['uploaded' => array_map([$this, 'pickerItem'], $uploaded), 'errors' => $errors], $uploaded || !$errors ? 200 : 422);
        }
        $msg = $uploaded ? count($uploaded) . ' file(s) uploaded.' . (array_filter($uploaded, fn($m) => $m['kind'] === 'image') ? ' Remember to add alt text.' : '') : null;
        $this->redirect('media/', $msg, $errors ? implode(' ', $errors) : null);
    }

    public function update(int $id): void
    {
        $this->requireCsrf();
        $m = MediaLibrary::find($id) ?? $this->redirect('media/', null, 'File not found.');
        $alt = mb_substr($this->input('alt'), 0, 255);
        $title = mb_substr($this->input('title', $m['title']), 0, 255);
        $cat = array_key_exists('category_id', $_POST) ? MediaLibrary::validCategory((int) $_POST['category_id'] ?: null) : $m['category_id'];
        Database::connection()->prepare('UPDATE media SET alt = ?, title = ?, category_id = ? WHERE id = ?')->execute([$alt, $title, $cat, $id]);
        if ($this->wantsJson()) {
            $this->json(['ok' => true, 'alt' => $alt]);
        }
        $this->redirect("media/{$id}/", 'Saved. The alt text is applied everywhere this image is used.');
    }

    /** POST media/{id}/replace: new file for the same media item (same id, alt, category; used everywhere at once). */
    public function replace(int $id): void
    {
        $this->requireCsrf();
        MediaLibrary::find($id) ?? $this->redirect('media/', null, 'File not found.');
        $file = $_FILES['file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $this->redirect("media/{$id}/", null, $file && $file['error'] === UPLOAD_ERR_INI_SIZE ? 'Upload too large for the server limit.' : 'Choose a file to upload.');
        }
        $err = MediaLibrary::replace($id, $file);
        if ($err) {
            $this->redirect("media/{$id}/", null, $err);
        }
        $this->redirect("media/{$id}/", 'File replaced. Every page, featured image and author photo that uses it now shows the new file.');
    }

    public function delete(int $id): void
    {
        $this->requireCsrf();
        $m = MediaLibrary::find($id);
        if ($m && MediaLibrary::usage($id) && $this->input('force') !== '1') {
            $this->redirect("media/{$id}/", null, 'This file is still in use. Remove it from the listed content first, or confirm deletion anyway.');
        }
        MediaLibrary::delete($id);
        $this->redirect('media/', $m ? "“{$m['original_name']}” deleted." : null);
    }

    /** POST media/bulk - move selected files to a category. */
    public function bulk(): void
    {
        $this->requireCsrf();
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        if (!$ids) {
            $this->redirect('media/', null, 'Select at least one file.');
        }
        $cat = MediaLibrary::validCategory((int) $this->input('category_id') ?: null);
        $in = implode(',', array_fill(0, count($ids), '?'));
        Database::connection()->prepare("UPDATE media SET category_id = ? WHERE id IN ({$in})")->execute([$cat, ...$ids]);
        $back = $this->input('back');
        $this->redirect('media/' . (str_starts_with($back, '?') ? $back : ''), count($ids) . ' file(s) moved.');
    }

    // ---- categories management ----------------------------------------------------------

    public function categories(): void
    {
        $this->render('media/categories', ['title' => 'Media categories', 'subActive' => 'categories', 'categories' => MediaLibrary::categories()]);
    }

    public function saveCategory(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        $name = mb_substr($this->input('name'), 0, 80);
        if ($name === '') {
            $this->redirect('media/categories/', null, 'Name is required.');
        }
        $slug = \App\Core\Slug::make($name) ?: 'kategorija';
        $dupe = $db->prepare('SELECT COUNT(*) FROM media_categories WHERE slug = ? AND id <> ?');
        $dupe->execute([$slug, $id ?? 0]);
        if ($dupe->fetchColumn()) {
            $this->redirect('media/categories/', null, "Category “{$name}” already exists.");
        }
        $order = (int) $this->input('sort_order');
        if ($id) {
            $db->prepare('UPDATE media_categories SET name = ?, slug = ?, sort_order = ? WHERE id = ?')->execute([$name, $slug, $order, $id]);
        } else {
            $order = $order ?: (int) $db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM media_categories')->fetchColumn();
            $db->prepare('INSERT INTO media_categories (name, slug, sort_order) VALUES (?, ?, ?)')->execute([$name, $slug, $order]);
        }
        $this->redirect('media/categories/', 'Category saved.');
    }

    /** Icon browser: Tabler outline icons, click to copy the {icon:name} placeholder. */
    public function icons(): void
    {
        $this->render('media/icons', [
            'title' => 'Icons', 'subActive' => 'icons',
            'version' => trim((string) @file_get_contents(BASE_PATH . '/resources/icons/tabler/VERSION')),
            'count' => count(\App\Core\Icons::all()),
        ]);
    }

    /** {name: [category, tags, inner SVG]} for the icon browser; cached by the browser per Tabler version. */
    public function iconsData(): void
    {
        $meta = json_decode((string) file_get_contents(BASE_PATH . '/resources/icons/tabler/meta.json'), true) ?: [];
        $out = [];
        foreach (\App\Core\Icons::all() as $name => $inner) {
            $out[$name] = [$meta[$name][0] ?? '', implode(' ', $meta[$name][1] ?? []), $inner];
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, max-age=86400');
        echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function deleteCategory(int $id): void
    {
        $this->requireCsrf();
        Database::connection()->prepare('DELETE FROM media_categories WHERE id = ?')->execute([$id]); // files become "Uncategorized"
        $this->redirect('media/categories/', 'Category deleted. Its files are now uncategorized; the files themselves were kept.');
    }

    /** JSON list for the media picker modal. */
    public function picker(): void
    {
        [$w, $a] = $this->filters();
        $s = Database::connection()->prepare("SELECT * FROM media m WHERE {$w} ORDER BY m.created_at DESC, m.id DESC LIMIT 120");
        $s->execute($a);
        $this->json(['items' => array_map([$this, 'pickerItem'], $s->fetchAll()), 'categories' => MediaLibrary::categories()]);
    }

    private function pickerItem(array $m): array
    {
        return ['id' => (int) $m['id'], 'url' => $m['path'], 'kind' => $m['kind'], 'name' => $m['original_name'], 'category' => $m['category_id'] ? (int) $m['category_id'] : null,
                'alt' => $m['alt'], 'width' => $m['width'] ? (int) $m['width'] : null, 'height' => $m['height'] ? (int) $m['height'] : null];
    }

    private function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }
}
