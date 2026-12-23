<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\ContentRepo;
use App\Cms\HtmlGuard;
use App\Cms\MediaLibrary;
use App\Cms\PageAssets;
use App\Core\Database;
use App\Core\Redirects;
use App\Core\Settings;
use App\Core\Slug;

final class ContentController extends AdminController
{
    public const SECTION = 'content';
    private const PER_PAGE = 25;

    public function index(): void
    {
        $db = Database::connection();
        $where = ['1=1'];
        $args = [];
        $categories = ContentRepo::categories();
        // Default: all content, most recently updated first. ?category=ID narrows it down.
        $catParam = $this->input('category');
        if ($cat = (int) $catParam) { $where[] = 'c.category_id = ?'; $args[] = $cat; }
        if (in_array($status = $this->input('status'), ['draft', 'published'], true)) { $where[] = 'c.status = ?'; $args[] = $status; }
        if ($q = $this->input('q')) { $where[] = '(c.title LIKE ? OR c.path LIKE ?)'; $args[] = "%{$q}%"; $args[] = "%{$q}%"; }
        $w = implode(' AND ', $where);

        $count = $db->prepare("SELECT COUNT(*) FROM content c WHERE {$w}");
        $count->execute($args);
        $total = (int) $count->fetchColumn();
        $page = max(1, (int) $this->input('page', '1'));
        $offset = ($page - 1) * self::PER_PAGE;

        $s = $db->prepare(
            "SELECT c.id, c.title, c.path, c.status, c.created_at, c.updated_at, c.published_at, c.meta_title, c.meta_description, c.robots,
                    c.pending_js IS NOT NULL AS awaiting_js, c.pending_publish, c.pending_changes IS NOT NULL AS awaiting_changes,
                    cat.name AS category, cat.noindex AS cat_noindex, par.id AS parent_id, par.title AS parent_title,
                    IF(fm.kind = 'image', fm.path, NULL) AS thumb, fm.alt AS thumb_alt,
                    u.id AS author_id, u.name AS author, am.path AS author_avatar
             FROM content c JOIN categories cat ON cat.id = c.category_id
             LEFT JOIN content par ON par.id = c.parent_id
             LEFT JOIN media fm ON fm.id = c.featured_media_id
             LEFT JOIN users u ON u.id = c.author_id
             LEFT JOIN media am ON am.id = u.avatar_media_id
             WHERE {$w} ORDER BY c.updated_at DESC, c.id DESC LIMIT " . self::PER_PAGE . " OFFSET {$offset}"
        );
        $s->execute($args);

        $this->render('content/index', [
            'title' => 'Content',
            'items' => $items = $s->fetchAll(),
            'votes' => \App\Cms\Votes::counts(array_column($items, 'id')),
            'categories' => $categories,
            'filters' => ['category' => $cat, 'status' => $status, 'q' => $q],
            'page' => $page,
            'pages' => (int) ceil($total / self::PER_PAGE),
            'total' => $total,
            'homepageId' => (int) Settings::get('homepage_content_id'),
        ]);
    }

    public function create(): void
    {
        $cats = ContentRepo::categories();
        $catId = (int) $this->input('category') ?: (int) ($cats[0]['id'] ?? 0);
        $this->form([
            'id' => null, 'category_id' => $catId, 'parent_id' => (int) $this->input('parent') ?: null, 'title' => '', 'slug' => '', 'excerpt' => '', 'body' => '', 'css' => '', 'js' => '',
            'status' => 'draft', 'meta_title' => '', 'meta_description' => '', 'focus_keyword' => '',
            'canonical_url' => '', 'robots' => 'inherit', 'featured_media_id' => null, 'published_at' => null, 'path' => '',
            'author_id' => $this->user['id'],
        ]);
    }

    public function edit(int $id): void
    {
        $item = ContentRepo::find($id) ?? $this->redirect('content/', null, 'Content not found.');
        $this->form($item);
    }

    private function form(array $item): void
    {
        $this->render('content/form', [
            'title' => $item['id'] ? 'Edit: ' . $item['title'] : 'Add content',
            'subActive' => $item['id'] ? 'list' : 'new',
            'item' => $item,
            'categories' => ContentRepo::categories(),
            'parents' => ContentRepo::parentOptions($item['id'] ? (int) $item['id'] : null),
            'children' => $item['id'] ? Database::connection()->query('SELECT id, title, path, status FROM content WHERE parent_id = ' . (int) $item['id'] . ' ORDER BY title')->fetchAll() : [],
            'featured' => $item['featured_media_id'] ? MediaLibrary::find((int) $item['featured_media_id']) : null,
            'siteName' => Settings::get('site_name'),
            'siteUrl' => rtrim((string) Settings::get('site_url'), '/'),
            'titleTemplate' => Settings::get('title_template'),
            'canEditJs' => $this->canEditJs(),
            'authors' => \App\Cms\Authors::options(),
            'profileOf' => $item['id'] ? \App\Cms\Authors::forProfile((int) $item['id']) : null,
            'review' => $this->review($item),
            'votes' => $item['id'] ? (\App\Cms\Votes::counts([(int) $item['id']])[(int) $item['id']] ?? ['likes' => 0, 'dislikes' => 0]) : null,
            'proposal' => $this->proposal($item),
        ]);
    }

    /** JavaScript an AI assistant sent through the API that waits for an administrator. */
    private function review(array $item): ?array
    {
        if (($item['pending_js'] ?? null) === null) {
            return null;
        }
        $k = Database::connection()->prepare('SELECT name FROM api_keys WHERE id = ?');
        $k->execute([(int) $item['pending_key_id']]);
        return ['js' => (string) $item['pending_js'], 'current' => (string) $item['js'], 'publish' => (bool) $item['pending_publish'],
                'at' => $item['pending_at'], 'key' => $k->fetchColumn() ?: 'an API key', 'flags' => \App\Cms\CodeGuard::jsFlags((string) $item['pending_js'])];
    }

    /** Changes to a published item proposed through the API (key with "changes to published content wait for approval"). */
    private function proposal(array $item): ?array
    {
        $p = ($item['pending_changes'] ?? null) !== null ? json_decode((string) $item['pending_changes'], true) : null;
        if (!$p || empty($p['fields'])) {
            return null;
        }
        $k = Database::connection()->prepare('SELECT name FROM api_keys WHERE id = ?');
        $k->execute([(int) $p['key_id']]);
        $labels = ['title' => 'Title', 'slug' => 'Slug', 'path' => 'URL', 'parent_id' => 'Parent page', 'category_id' => 'Section', 'excerpt' => 'Excerpt',
                   'body' => 'Content', 'css' => 'Page CSS', 'author_id' => 'Author', 'status' => 'Status', 'meta_title' => 'Meta title',
                   'meta_description' => 'Meta description', 'focus_keyword' => 'Focus keyword', 'featured_media_id' => 'Featured image', 'published_at' => 'Published at'];
        $rows = [];
        foreach ($p['fields'] as $f => $v) {
            $rows[] = ['label' => $labels[$f] ?? $f, 'field' => $f, 'old' => (string) ($item[$f] ?? ''), 'new' => (string) $v,
                       'diff' => in_array($f, ['body', 'css'], true) ? \App\Cms\TextDiff::lines((string) ($item[$f] ?? ''), (string) $v) : null];
        }
        return ['key' => $k->fetchColumn() ?: 'an API key', 'at' => $p['at'] ?? null, 'rows' => $rows];
    }

    /** Apply (or discard) the proposed changes. Logged in the API log with the replaced version, so it can be undone there. */
    public function reviewChanges(int $id, bool $approve): void
    {
        $this->requireCsrf();
        if (!$this->canEditJs()) {
            $this->redirect("content/{$id}/edit/", null, 'Only administrators may approve changes from the API.');
        }
        $item = ContentRepo::find($id) ?? $this->redirect('content/', null, 'Content not found.');
        $p = $item['pending_changes'] !== null ? json_decode((string) $item['pending_changes'], true) : null;
        if (!$p || empty($p['fields'])) {
            $this->redirect("content/{$id}/edit/", null, 'No changes wait for approval.');
        }
        $db = Database::connection();
        $cols = ['category_id', 'parent_id', 'title', 'slug', 'path', 'excerpt', 'body', 'css', 'author_id', 'status', 'meta_title',
                 'meta_description', 'focus_keyword', 'featured_media_id', 'published_at'];
        $fields = array_intersect_key((array) $p['fields'], array_flip($cols));
        if ($approve && $fields) {
            $db->prepare('UPDATE content SET ' . implode(', ', array_map(fn($c) => "{$c} = ?", array_keys($fields))) . ', pending_changes = NULL WHERE id = ?')
               ->execute([...array_values($fields), $id]);
            ContentRepo::afterChange($id, array_merge($item, $fields), $item);
        } else {
            $db->prepare('UPDATE content SET pending_changes = NULL WHERE id = ?')->execute([$id]);
        }
        $what = $approve ? 'Approved API changes (' . implode(', ', array_keys($fields)) . ')' : 'Rejected API changes';
        $db->prepare('INSERT INTO api_log (key_id, method, path, status, content_id, summary, before_json, ip, created_at) VALUES (NULL, ?, ?, 200, ?, ?, ?, ?, UTC_TIMESTAMP())')
           ->execute(['ADMIN', $approve ? 'approve-changes' : 'reject-changes', $id, mb_substr("{$what} of \"{$item['title']}\" (by {$this->user['email']})", 0, 255),
                      $approve ? json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, $_SERVER['REMOTE_ADDR'] ?? null]);
        $this->redirect("content/{$id}/edit/", $approve ? 'Changes approved: they are live now. The previous version is in the API log (Restore).' : 'Changes rejected. The page stays as it was.');
    }

    /** Approve (or reject) the pending JavaScript; approving also publishes when the assistant asked for it. Logged in the API log, so it can be undone. */
    public function reviewJs(int $id, bool $approve): void
    {
        $this->requireCsrf();
        if (!$this->canEditJs()) {
            $this->redirect("content/{$id}/edit/", null, 'Only administrators may approve JavaScript.');
        }
        $item = ContentRepo::find($id) ?? $this->redirect('content/', null, 'Content not found.');
        if ($item['pending_js'] === null) {
            $this->redirect("content/{$id}/edit/", null, 'Nothing waits for approval.');
        }
        $db = Database::connection();
        $publish = $approve && $item['pending_publish'] && $item['status'] !== 'published';
        if ($approve) {
            $db->prepare("UPDATE content SET js = pending_js, status = IF(?, 'published', status), published_at = IF(?, COALESCE(published_at, UTC_TIMESTAMP()), published_at),
                          pending_js = NULL, pending_publish = 0, pending_key_id = NULL, pending_at = NULL WHERE id = ?")->execute([(int) $publish, (int) $publish, $id]);
            if ($publish) {
                $db->prepare('DELETE FROM redirects WHERE source_path = ?')->execute([$item['path']]);
                $db->prepare('DELETE FROM not_found_log WHERE path = ?')->execute([$item['path']]);
            }
        } else {
            $db->prepare('UPDATE content SET pending_js = NULL, pending_publish = 0, pending_key_id = NULL, pending_at = NULL WHERE id = ?')->execute([$id]);
        }
        PageAssets::purge($id);
        $what = $approve ? ('Approved JavaScript' . ($publish ? ' and published' : '')) : 'Rejected JavaScript';
        $db->prepare('INSERT INTO api_log (key_id, method, path, status, content_id, summary, before_json, ip, created_at) VALUES (NULL, ?, ?, 200, ?, ?, ?, ?, UTC_TIMESTAMP())')
           ->execute(['ADMIN', $approve ? 'approve-js' : 'reject-js', $id, mb_substr("{$what} of \"{$item['title']}\" (by {$this->user['email']})", 0, 255),
                      json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $_SERVER['REMOTE_ADDR'] ?? null]);
        $this->redirect("content/{$id}/edit/", $approve ? ($publish ? 'JavaScript approved and the page published.' : 'JavaScript approved; it runs on the page now.') : 'JavaScript rejected. The page keeps its previous JavaScript.');
    }

    public function save(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        $old = $id ? ContentRepo::find($id) : null;
        if ($id && !$old) {
            $this->redirect('content/', null, 'Content not found.');
        }

        $title = mb_substr($this->input('title'), 0, 255);
        $category = ContentRepo::category((int) $this->input('category_id'));
        if ($title === '' || !$category) {
            $this->redirect($id ? "content/{$id}/edit/" : 'content/new/', null, 'Title and category are required.');
        }

        // Parent: must exist and must not be the item itself or one of its descendants (no loops).
        $parentId = (int) $this->input('parent_id') ?: null;
        if ($parentId && (!ContentRepo::find($parentId) || ($id && ($parentId === $id || in_array($parentId, ContentRepo::descendantIds($id), true))))) {
            $parentId = null;
        }
        $slug = Slug::make($this->input('slug') ?: $title) ?: 'untitled';
        $slug = ContentRepo::uniqueSlug($category, mb_substr($slug, 0, 190), $id, $parentId);
        $path = ContentRepo::buildPath($category, $slug, $parentId);
        $status = $this->input('status') === 'published' ? 'published' : 'draft';
        $robots = in_array($r = $this->input('robots'), ['inherit', 'index', 'noindex'], true) ? $r : 'inherit';
        $featured = (int) $this->input('featured_media_id') ?: null;
        if ($featured && !MediaLibrary::find($featured)) {
            $featured = null;
        }
        $canonical = $this->input('canonical_url');
        if ($canonical !== '' && !filter_var($canonical, FILTER_VALIDATE_URL) && !str_starts_with($canonical, '/')) {
            $canonical = '';
        }
        $publishedAt = null;
        if ($status === 'published') {
            $in = $this->input('published_at');
            $tz = new \DateTimeZone(Settings::get('timezone') ?: 'UTC');
            $publishedAt = $in !== ''
                ? (new \DateTimeImmutable($in, $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')
                : ($old['published_at'] ?? gmdate('Y-m-d H:i:s'));
        }
        $body = (string) ($_POST['body'] ?? '');
        $removed = [];
        if (!$this->canEditJs()) {
            [$body, $removed] = HtmlGuard::clean($body); // no <script>/onclick=… in HTML either
        }
        $css = (string) ($_POST['css'] ?? '');
        // Page JavaScript runs in every visitor's browser: only administrators may change it.
        $js = $this->canEditJs() ? (string) ($_POST['js'] ?? '') : (string) ($old['js'] ?? '');

        // Test JavaScript needs no approval, so only an administrator may take it to a public section.
        $leavesTesting = $old && empty($category['is_testing']) && trim($js) !== '' && !empty(ContentRepo::category((int) $old['category_id'])['is_testing']);
        if ($leavesTesting && !$this->canEditJs()) {
            $this->redirect("content/{$id}/edit/", null, 'This test has JavaScript. Only an administrator may move it to a public section. Nothing was saved.');
        }

        $fields = [
            'category_id' => $category['id'], 'parent_id' => $parentId, 'title' => $title, 'slug' => $slug, 'path' => $path,
            'excerpt' => $this->input('excerpt'), 'body' => $body, 'css' => $css, 'js' => $js, 'status' => $status,
            'meta_title' => mb_substr($this->input('meta_title'), 0, 255),
            'meta_description' => mb_substr($this->input('meta_description'), 0, 400),
            'focus_keyword' => mb_substr($this->input('focus_keyword'), 0, 120),
            'canonical_url' => mb_substr($canonical, 0, 500), 'robots' => $robots,
            'featured_media_id' => $featured, 'published_at' => $publishedAt,
            'author_id' => $this->authorInput(),
        ];

        if ($id) {
            $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($fields)));
            $db->prepare("UPDATE content SET {$set} WHERE id = ?")->execute([...array_values($fields), $id]);
            // Keep old links alive: published URL changed -> automatic 301.
            if ($old['status'] === 'published' && $old['path'] !== $path) {
                Redirects::auto($old['path'], $path);
            }
            if ($old['path'] !== $path) {
                ContentRepo::rebuildChildPaths($id); // children follow (with 301s)
            }
        } else {
            $cols = implode(', ', array_keys($fields));
            $ph = implode(', ', array_fill(0, count($fields), '?'));
            $db->prepare("INSERT INTO content ({$cols}) VALUES ({$ph})")->execute(array_values($fields));
            $id = (int) $db->lastInsertId();
        }
        // A published URL must not be shadowed by an old redirect.
        if ($status === 'published') {
            $db->prepare('DELETE FROM redirects WHERE source_path = ?')->execute([$path]);
            $db->prepare('DELETE FROM not_found_log WHERE path = ?')->execute([$path]);
        }
        ContentRepo::syncMediaUsage($id, $featured, $body);
        PageAssets::purge($id);
        // Author profile page: the header shows users.bio, so an edited excerpt goes back to the user record.
        if ($old && $old['excerpt'] !== $fields['excerpt'] && ($profile = \App\Cms\Authors::forProfile($id))) {
            $bio = mb_substr(preg_replace('/\s+/u', ' ', $fields['excerpt']) ?? '', 0, 600);
            $db->prepare('UPDATE users SET bio = ? WHERE id = ?')->execute([$bio, $profile['id']]);
        }

        $msg = 'Saved.';
        if ($old && $old['status'] === 'published' && $old['path'] !== $path) {
            $msg .= " URL changed - a 301 redirect from {$old['path']} was created.";
        }
        if ($leavesTesting) {
            $msg .= ' Its JavaScript was never reviewed as a test: check the JS tab, it now runs for every visitor once published.';
        }
        $this->redirect("content/{$id}/edit/", $msg, $removed
            ? 'Removed executable code (only administrators may add JavaScript): ' . implode(', ', $removed) . '.' : null);
    }

    /**
     * Preview of the unsaved editor state, rendered with the real site layout into the editor's sandboxed iframe
     * (sandbox without allow-same-origin: page JS can't reach the admin session).
     */
    public function preview(): void
    {
        $this->requireCsrf();
        $id = (int) $this->input('id');
        $old = $id ? ContentRepo::find($id) : null;
        $category = ContentRepo::category((int) $this->input('category_id')) ?? ContentRepo::categories()[0] ?? null;
        if (!$category) {
            exit('No category.');
        }
        $title = $this->input('title') ?: 'Untitled';
        $item = [
            'id' => $id, 'category_id' => $category['id'], 'title' => $title,
            'slug' => $old['slug'] ?? Slug::make($title), 'path' => $old['path'] ?? ContentRepo::buildPath($category, Slug::make($title) ?: 'preview'),
            'excerpt' => $this->input('excerpt'), 'body' => $this->canEditJs() ? (string) ($_POST['body'] ?? '') : HtmlGuard::clean((string) ($_POST['body'] ?? ''))[0],
            'css' => (string) ($_POST['css'] ?? ''),
            'js' => $this->canEditJs() ? (string) ($_POST['js'] ?? '') : (string) ($old['js'] ?? ''),
            'status' => 'draft', 'meta_title' => $this->input('meta_title'), 'meta_description' => $this->input('meta_description'),
            'focus_keyword' => '', 'canonical_url' => '', 'robots' => 'noindex',
            'featured_media_id' => (int) $this->input('featured_media_id') ?: null,
            'published_at' => $old['published_at'] ?? null, 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_at' => $old['created_at'] ?? gmdate('Y-m-d H:i:s'),
            'author_id' => $author = $this->authorInput(), 'author_name' => $author ? $this->userName($author) : null,
            'category_name' => $category['name'], 'url_prefix' => $category['url_prefix'], 'cat_noindex' => $category['noindex'], 'show_date' => $category['show_date'],
        ];
        header_remove('X-Frame-Options'); // shown in the editor's iframe (same origin, sandboxed)
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups; frame-ancestors 'self'");
        (new SiteController())->preview($item);
    }

    /** Author chosen in the editor; empty = no named author (the company). */
    private function authorInput(): ?int
    {
        $id = (int) $this->input('author_id') ?: null;
        return $id && $this->userName($id) !== null ? $id : null;
    }

    private function userName(int $id): ?string
    {
        $s = Database::connection()->prepare('SELECT name, email FROM users WHERE id = ?');
        $s->execute([$id]);
        $u = $s->fetch();
        return $u ? (string) ($u['name'] ?: $u['email']) : null;
    }

    private function canEditJs(): bool
    {
        return $this->user['role'] === 'admin';
    }

    public function delete(int $id): void
    {
        $this->requireCsrf();
        $item = ContentRepo::find($id);
        if ($item) {
            $db = Database::connection();
            // Children move up one level (to the deleted item's parent) and get new URLs with 301s.
            $kids = $db->query('SELECT id FROM content WHERE parent_id = ' . (int) $id)->fetchAll(\PDO::FETCH_COLUMN);
            $db->prepare('UPDATE content SET parent_id = ? WHERE parent_id = ?')->execute([$item['parent_id'], $id]);
            $db->prepare('DELETE FROM content WHERE id = ?')->execute([$id]);
            foreach ($kids as $kid) {
                $this->rehome((int) $kid);
            }
            PageAssets::purge($id);
            if ((int) Settings::get('homepage_content_id') === $id) {
                Settings::save(['homepage_content_id' => '']);
            }
        }
        $this->redirect('content/', $item
            ? "“{$item['title']}” deleted." . (!empty($kids) ? ' Its ' . count($kids) . ' subpage(s) moved up one level (301 redirects added).' : '') . " If it was public, visits to {$item['path']} will show up under 404 - add a redirect there."
            : null);
    }

    /** Recompute one item's URL from its (new) parent or category, then its descendants. */
    private function rehome(int $id): void
    {
        $r = ContentRepo::find($id);
        $cat = $r ? ContentRepo::category((int) $r['category_id']) : null;
        if (!$r || !$cat) {
            return;
        }
        $parentId = $r['parent_id'] ? (int) $r['parent_id'] : null;
        $slug = ContentRepo::uniqueSlug($cat, $r['slug'], $id, $parentId);
        $new = ContentRepo::buildPath($cat, $slug, $parentId);
        if ($new !== $r['path']) {
            Database::connection()->prepare('UPDATE content SET slug = ?, path = ? WHERE id = ?')->execute([$slug, $new, $id]);
            if ($r['status'] === 'published') {
                Redirects::auto($r['path'], $new);
            }
            PageAssets::purge($id);
            ContentRepo::rebuildChildPaths($id);
        }
    }
}
