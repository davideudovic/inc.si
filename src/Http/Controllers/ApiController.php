<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\ApiGuide;
use App\Cms\ApiKeys;
use App\Cms\CodeGuard;
use App\Cms\ContentRepo;
use App\Cms\HtmlGuard;
use App\Cms\MediaLibrary;
use App\Core\Config;
use App\Core\Database;
use App\Core\Icons;
use App\Core\Settings;
use App\Core\Slug;

/**
 * REST API for AI assistants: /api/v1/… (keys in Admin → API). JSON in, JSON out.
 * Articles and pages: list, read, create, update (never delete), within the key's permissions (ApiKeys: author, create, edit scope,
 * sections, publish, approval of changes to live content, URL lock, daily limit, forms list, e-mail to admins). Media: list, read, upload, alt text.
 * Testing section (categories.is_testing): published at once for every key, because the pages open only with a password. New page CSS/JS
 * there needs only the person's yes in the chat (confirm_code: true), no approval in the admin; leaving the section, JS waits for approval.
 * Forms: list only (follow-up e-mails are run by the central lead system).
 * Every request is logged in api_log; updates keep the previous content row there (Restore in the admin).
 */
final class ApiController
{
    private const RATE_PER_MINUTE = 120;
    private const MAX_UPLOAD = 20 * 1024 * 1024;
    private const WRITABLE = ['title', 'slug', 'parent_id', 'excerpt', 'body', 'css', 'js', 'author_id', 'meta_title', 'meta_description', 'focus_keyword', 'featured_media_id', 'status', 'published_at', 'category'];

    private array $key;
    private ?int $logContent = null;
    private ?int $logMedia = null;
    private ?int $logAutomation = null;
    private ?string $logSummary = null;
    private ?string $logBefore = null;
    private bool $logPublished = false;

    // ---- Entry points (routes in public/index.php) ---------------------------------

    public function handle(string $action, ?int $id = null): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        if ($action === 'openapi') {
            $this->out(\App\Cms\ApiSpec::openapi($this->baseUrl()));
        }
        [$key, $err] = ApiKeys::fromRequest();
        if (!$key) {
            header('WWW-Authenticate: Bearer realm="inc.si API"');
            $this->fail(401, 'unauthorized', $err);
        }
        $this->run($key, $action, $id);
    }

    private function run(array $key, string $action, ?int $id): void
    {
        $this->key = $key;
        if (ApiKeys::recentRequests((int) $key['id']) >= self::RATE_PER_MINUTE) {
            header('Retry-After: 60');
            $this->fail(429, 'rate_limited', 'Too many requests: at most ' . self::RATE_PER_MINUTE . ' per minute.');
        }
        ApiKeys::touch((int) $key['id']);
        if (!$key['instructions_read_at'] && !in_array($action, ['instructions', 'index'], true)) {
            $this->fail(428, 'read_instructions_first', 'Read the instructions first: GET /api/v1/instructions. They explain how to publish and the site\'s graphic identity.');
        }
        $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($action === 'forms' && !$key['can_automations']) {
            $this->fail(403, 'forbidden', 'Your key has no access to the list of forms.');
        }
        match ($action) {
            'index' => $this->index(),
            'instructions' => $this->instructions(),
            'categories' => $this->out(['categories' => array_values(array_map(fn($c) => $this->categoryOut($c),
                array_filter(ApiGuide::categories(), fn($c) => in_array($c['slug'], ApiKeys::categories($this->key), true))))]),
            'authors' => $this->listAuthors(),
            'elements' => $this->elements(),
            'icons' => $this->icons(),
            'content' => $m === 'GET' ? $this->listContent() : $this->createContent(),
            'content.one' => $m === 'GET' ? $this->showContent((int) $id) : $this->updateContent((int) $id),
            'media' => $m === 'GET' ? $this->listMedia() : $this->uploadMedia(),
            'media.one' => $m === 'GET' ? $this->showMedia((int) $id) : $this->updateMedia((int) $id),
            'forms' => $this->listForms(),
            default => $this->fail(404, 'not_found', 'Unknown endpoint. See GET /api/v1/instructions.'),
        };
    }

    // ---- Info --------------------------------------------------------------------

    private function index(): void
    {
        $this->out([
            'api' => 'inc.si content API', 'version' => ApiGuide::VERSION,
            'start_here' => $this->baseUrl() . '/api/v1/instructions',
            'openapi' => $this->baseUrl() . '/api/v1/openapi.json',
            'key' => $this->keyOut(),
            'instructions_read' => (bool) $this->key['instructions_read_at'],
        ]);
    }

    private function instructions(): void
    {
        if (!$this->key['instructions_read_at']) {
            Database::connection()->prepare('UPDATE api_keys SET instructions_read_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$this->key['id']]);
            $this->logSummary = 'Read the instructions (first time)';
        }
        $md = ApiGuide::instructions($this->key, $this->baseUrl());
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/markdown')) {
            $this->log(200);
            header('Content-Type: text/markdown; charset=utf-8');
            echo $md;
            exit;
        }
        $this->out(['version' => ApiGuide::VERSION, 'format' => 'markdown', 'instructions' => $md,
                    'next' => 'GET /api/v1/elements to see the components you can use.']);
    }

    private function elements(): void
    {
        $id = (string) ($_GET['id'] ?? '');
        if ($id !== '') {
            // One id, or several separated by commas (c-faq,c-notice,c-warning) to get them in one call.
            $ids = array_values(array_unique(array_filter(array_map('trim', explode(',', $id)))));
            $found = [];
            foreach (array_slice($ids, 0, 20) as $one) {
                if ($c = ApiGuide::components(true, $one)) $found[$one] = $c[0];
            }
            $missing = array_values(array_diff($ids, array_keys($found)));
            if (!$found) {
                $this->fail(404, 'not_found', 'No element "' . implode('", "', $missing) . '". GET /api/v1/elements lists them.');
            }
            $this->out(count($ids) === 1 ? ['element' => reset($found)] : ['elements' => array_values($found)] + ($missing ? ['not_found' => $missing] : []));
        }
        $this->out([
            'components' => ApiGuide::components(false),
            'placeholders' => ApiGuide::placeholders(),
            'how_to_use' => 'GET /api/v1/elements?id=<id> returns the HTML; several at once with id=c-faq,c-notice,c-warning (at most 20). Copy it into the body and change only texts, links and images.',
        ]);
    }

    private function icons(): void
    {
        $q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        $names = array_keys(Icons::all());
        if ($q !== '') {
            $names = array_values(array_filter($names, fn($n) => str_contains($n, $q)));
        }
        $this->out(['total' => count($names), 'icons' => array_slice($names, 0, 200), 'usage' => '{icon:NAME 24} in the body; sizes ' . implode(', ', Icons::SIZES) . '.']);
    }

    // ---- Content -----------------------------------------------------------------

    private function listContent(): void
    {
        $cats = ApiKeys::categories($this->key);
        [$editSql, $editArgs] = $this->editScopeSql();
        $where = ['cat.slug IN (' . implode(',', array_fill(0, count($cats), '?')) . ')', "(c.status = 'published' OR {$editSql})"];
        $args = [...$cats, ...$editArgs];
        if (($cat = (string) ($_GET['category'] ?? '')) !== '') { $where[] = '(cat.slug = ? OR cat.id = ?)'; $args[] = $cat; $args[] = (int) $cat; }
        if (in_array($st = (string) ($_GET['status'] ?? ''), ['draft', 'published'], true)) { $where[] = 'c.status = ?'; $args[] = $st; }
        if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') { $where[] = '(c.title LIKE ? OR c.path LIKE ? OR c.excerpt LIKE ?)'; array_push($args, "%{$q}%", "%{$q}%", "%{$q}%"); }
        $per = max(1, min(50, (int) ($_GET['per_page'] ?? 20)));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $w = implode(' AND ', $where);
        $db = Database::connection();
        $cnt = $db->prepare("SELECT COUNT(*) FROM content c JOIN categories cat ON cat.id = c.category_id WHERE {$w}");
        $cnt->execute($args);
        $s = $db->prepare("SELECT c.id, c.title, c.path, c.status, c.excerpt, c.parent_id, c.featured_media_id, c.author_id, c.published_at, c.updated_at,
                                  c.created_by_key_id, c.pending_changes IS NOT NULL AS awaiting_approval, cat.slug AS category
                           FROM content c JOIN categories cat ON cat.id = c.category_id WHERE {$w}
                           ORDER BY c.updated_at DESC LIMIT {$per} OFFSET " . (($page - 1) * $per));
        $s->execute($args);
        $items = array_map(fn($r) => ['awaiting_approval' => (bool) $r['awaiting_approval'], 'you_may_edit' => ApiKeys::mayEdit($this->key, $r, $r['category'])] + $r
            + ['url' => $this->baseUrl() . $r['path']], $s->fetchAll());
        $this->out(['total' => (int) $cnt->fetchColumn(), 'page' => $page, 'per_page' => $per, 'items' => $items]);
    }

    private function showContent(int $id): void
    {
        $this->out(['item' => $this->contentOut($this->ownContent($id))]);
    }

    private function createContent(): void
    {
        $in = $this->body();
        if (!$this->key['can_create']) {
            $this->fail(403, 'forbidden', 'Your key may not create new content, only edit what it is allowed to.');
        }
        $cat = $this->category($in['category'] ?? null);
        if (!$cat) {
            $this->fail(422, 'invalid', 'category is required: one of ' . implode(', ', ApiKeys::categories($this->key)) . '.');
        }
        if (trim((string) ($in['title'] ?? '')) === '') {
            $this->fail(422, 'invalid', 'title is required.');
        }
        $fixedWarn = $this->fixedAuthor($in);
        if (empty($in['author_id'])) {
            $this->fail(422, 'invalid', 'author_id is required: choose the author of this publication from GET /api/v1/authors (the company itself is one of them).');
        }
        $base = ['id' => null, 'category_id' => $cat['id'], 'parent_id' => null, 'title' => '', 'slug' => '', 'excerpt' => '', 'body' => '',
                 'status' => 'draft', 'meta_title' => '', 'meta_description' => '', 'focus_keyword' => '', 'featured_media_id' => null,
                 'published_at' => null, 'path' => '', 'robots' => 'inherit', 'canonical_url' => '', 'css' => '', 'js' => '', 'author_id' => null,
                 'pending_js' => null, 'pending_publish' => 0, 'pending_key_id' => null, 'pending_at' => null];
        [$fields, $warnings] = $this->prepare($in, $base, $cat);
        $warnings = [...$fixedWarn, ...$warnings];
        $fields['created_by_key_id'] = (int) $this->key['id'];
        $db = Database::connection();
        $cols = array_keys($fields);
        $db->prepare('INSERT INTO content (' . implode(', ', $cols) . ", robots, canonical_url) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ", 'inherit', '')")
           ->execute(array_values($fields));
        $id = (int) $db->lastInsertId();
        unset($fields['created_by_key_id']);
        ContentRepo::afterChange($id, $fields, null);
        $this->logContent = $id;
        $this->logSummary = "Created {$fields['status']}" . ($fields['pending_js'] !== null ? ' (JavaScript awaits approval)' : '') . ' "' . mb_substr($fields['title'], 0, 110) . '"';
        $this->notifyAdmins('ustvaril', $id, $fields['title'], $fields['status']);
        if ($fields['pending_js'] !== null) {
            $this->notifyApproval($id, $fields['title'], 'je ustvaril vsebino z JavaScriptom, ki ga mora odobriti administrator');
        } elseif ($fields['status'] === 'draft' && !$this->key['can_publish']) {
            $this->notifyApproval($id, $fields['title'], 'je ustvaril nov osnutek; ključ ne sme objavljati, zato ga objavi oseba');
        }
        $this->out(['item' => $this->contentOut(ContentRepo::find($id)), 'warnings' => $warnings], 201);
    }

    private function updateContent(int $id): void
    {
        $old = $this->ownContent($id);
        $oldCat = ContentRepo::category((int) $old['category_id']);
        if (!ApiKeys::mayEdit($this->key, $old, $oldCat['slug'] ?? null)) {
            $this->fail(403, 'forbidden', 'Your key may not change this item. It may edit: ' . mb_strtolower(ApiKeys::EDIT_SCOPES[$this->key['edit_scope']] ?? 'nothing') . '.');
        }
        $in = $this->body();
        if (!array_intersect(array_keys($in), self::WRITABLE)) {
            $this->fail(422, 'invalid', 'Nothing to change. Writable fields: ' . implode(', ', self::WRITABLE) . '.');
        }
        // Testing sections are behind a password: nothing there is live for visitors, so no review and no URL lock.
        $live = $old['status'] === 'published' && empty($oldCat['is_testing']);
        $review = $live && $this->key['review_live'];
        if ($live && !$review && !$this->key['can_publish']) {
            $this->fail(403, 'forbidden', 'This item is published and your key may only work on drafts. Ask a person to edit it, or to give your key publish permission.');
        }
        $warnings = $this->fixedAuthor($in, $old);
        // URL (slug, parent page, section): free on drafts; on published content only for a key that may publish
        // (afterChange() then adds a 301 from the old URL). A key that may publish may also edit what it publishes.
        if ($live && !$this->key['can_publish']) {
            $locked = [];
            if (array_key_exists('slug', $in) && Slug::make((string) $in['slug']) !== $old['slug']) $locked[] = 'slug';
            if (array_key_exists('parent_id', $in) && ((int) $in['parent_id'] ?: null) !== ($old['parent_id'] ? (int) $old['parent_id'] : null)) $locked[] = 'parent_id';
            if (array_key_exists('category', $in) && ($c = $this->category($in['category'])) && (int) $c['id'] !== (int) $old['category_id']) $locked[] = 'category';
            foreach (['slug', 'parent_id', 'category'] as $k) unset($in[$k]);
            if ($locked) $warnings[] = 'The URL of published content can only be changed by a key that may publish: ignored ' . implode(', ', $locked) . '.';
        }
        // A proposal for a published item builds on the earlier proposal, so several PATCHes add up.
        $pending = $review ? (json_decode((string) ($old['pending_changes'] ?? ''), true) ?: null) : null;
        $base = $pending ? array_merge($old, (array) $pending['fields']) : $old;
        $cat = isset($in['category']) ? $this->category($in['category']) : ContentRepo::category((int) $base['category_id']);
        if (!$cat) {
            $this->fail(422, 'invalid', 'category must be one of ' . implode(', ', ApiKeys::categories($this->key)) . '.');
        }
        [$fields, $w] = $this->prepare($in, $base, $cat, $review);
        $warnings = [...$warnings, ...$w];
        $db = Database::connection();
        $this->logContent = $id;
        $this->logBefore = json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($review) {
            // JavaScript keeps its own approval (pending_js); everything else waits in pending_changes.
            $jsCols = ['js', 'pending_js', 'pending_publish', 'pending_key_id', 'pending_at'];
            $changes = array_filter(array_diff_key($fields, array_flip($jsCols)), fn($v, $k) => (string) $v !== (string) ($old[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
            $proposal = $changes ? json_encode(['key_id' => (int) $this->key['id'], 'at' => gmdate('Y-m-d H:i:s'), 'fields' => $changes], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            $js = array_intersect_key($fields, array_flip($jsCols));
            $db->prepare('UPDATE content SET pending_changes = ?, ' . implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($js))) . ' WHERE id = ?')
               ->execute([$proposal, ...array_values($js), $id]);
            $this->logSummary = 'Proposed changes to published "' . mb_substr($old['title'], 0, 90) . '": ' . ($changes ? implode(', ', array_keys($changes)) : 'none (proposal withdrawn)');
            $warnings[] = $changes
                ? 'This item is published: your changes were saved as a proposal and go live when an administrator approves them (awaiting_approval.changes).'
                : 'Your proposal now matches the live version, so nothing waits for approval.';
            if ($changes) $this->notifyAdmins('predlagal spremembe objavljene vsebine', $id, $old['title'], 'čaka na odobritev');
            if ($changes && empty($old['pending_changes'])) {
                $this->notifyApproval($id, $old['title'], 'predlaga spremembe objavljene vsebine (' . implode(', ', array_keys($changes)) . ')');
            }
            if ($js['pending_js'] !== null && $js['pending_js'] !== ($old['pending_js'] ?? null)) {
                $this->notifyApproval($id, $old['title'], 'je dodal ali spremenil JavaScript strani, ki ga mora odobriti administrator');
            }
            $this->out(['item' => $this->contentOut(ContentRepo::find($id)), 'changed' => array_keys($changes), 'warnings' => $warnings]);
        }

        $db->prepare('UPDATE content SET ' . implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($fields))) . ' WHERE id = ?')
           ->execute([...array_values($fields), $id]);
        ContentRepo::afterChange($id, $fields, $old);
        $changed = array_keys(array_filter($fields, fn($v, $k) => (string) $v !== (string) ($old[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
        $this->logSummary = 'Updated "' . mb_substr($fields['title'], 0, 100) . '": ' . ($changed ? implode(', ', $changed) : 'no changes');
        if ($old['status'] === 'published' && $old['path'] !== $fields['path']) {
            $warnings[] = "URL changed: a 301 redirect from {$old['path']} was created.";
        }
        if ($changed) $this->notifyAdmins('spremenil', $id, $fields['title'], $fields['status']);
        if ($fields['pending_js'] !== null && $fields['pending_js'] !== ($old['pending_js'] ?? null)) {
            $this->notifyApproval($id, $fields['title'], 'je dodal ali spremenil JavaScript strani, ki ga mora odobriti administrator');
        }
        $this->out(['item' => $this->contentOut(ContentRepo::find($id)), 'changed' => $changed, 'warnings' => $warnings]);
    }

    /** Fixed author of the key: fill it in, refuse another. Returns warnings. */
    private function fixedAuthor(array &$in, ?array $old = null): array
    {
        if (!$this->key['author_id']) {
            return [];
        }
        $w = [];
        if (array_key_exists('author_id', $in) && (int) $in['author_id'] !== (int) $this->key['author_id']) {
            $w[] = 'The author is fixed for your key: author_id was ignored.';
        }
        if ($old === null) {
            $in['author_id'] = (int) $this->key['author_id'];
        } else {
            unset($in['author_id']); // existing items keep their author
        }
        return $w;
    }

    /** SQL (alias c) for "content this key may edit". @return array{0:string,1:list<int>} */
    private function editScopeSql(): array
    {
        return match ($this->key['edit_scope']) {
            'all' => ['1=1', []],
            'author' => ['c.author_id = ?', [(int) $this->key['author_id']]],
            'own' => ['c.created_by_key_id = ?', [(int) $this->key['id']]],
            default => ['0=1', []],
        };
    }

    /** E-mail to the administrators when the key has "notify_admins" on. Never stops the request. */
    /** Something now waits for a person: always e-mailed to the approval address (independent of notify_admins). */
    private function notifyApproval(int $id, string $title, string $what): void
    {
        \App\Cms\Approvals::notify($id, $title, $what, (string) $this->key['name'], $this->baseUrl());
    }

    private function notifyAdmins(string $did, int $id, string $title, string $status): void
    {
        if (!$this->key['notify_admins']) {
            return;
        }
        try {
            $to = Database::connection()->query("SELECT email FROM users WHERE role = 'admin' AND is_active = 1 AND email <> ''")->fetchAll(\PDO::FETCH_COLUMN);
            if (!$to) {
                return;
            }
            $edit = $this->baseUrl() . Config::get('app.admin_path') . "/content/{$id}/edit/";
            $statusSl = ['draft' => 'osnutek', 'published' => 'objavljeno'][$status] ?? $status;
            \App\Core\Mailer::send(array_values($to), "inc.si API: {$this->key['name']} je {$did} \"" . mb_substr($title, 0, 80) . '"',
                "Ključ API \"{$this->key['name']}\" je {$did} vsebino.\n\nNaslov: {$title}\nStatus: {$statusSl}\n\nPreglej: {$edit}\n"
                . "Vse zahteve ključa: " . $this->baseUrl() . Config::get('app.admin_path') . '/api/log/?key=' . (int) $this->key['id'] . "\n\n"
                . "Obvestila za ta ključ izklopite v Admin > API > Permissions.");
        } catch (\Throwable) {
            // the change is saved either way; a mail problem must not fail the API call
        }
    }

    /**
     * Validate input on top of $old; returns the columns to write and warnings.
     * $review: a proposal for a live public item. Its JavaScript columns are written to the live row, so there JS always waits for approval.
     */
    private function prepare(array $in, array $old, array $cat, bool $review = false): array
    {
        $warnings = [];
        $id = $old['id'] ? (int) $old['id'] : null;
        foreach (['robots', 'canonical_url'] as $k) {
            if (array_key_exists($k, $in)) {
                $warnings[] = "\"{$k}\" can't be set through the API and was ignored (SEO settings are made in the admin).";
            }
        }
        $hit = CodeGuard::fields(array_intersect_key($in, array_flip(['title', 'slug', 'excerpt', 'body', 'css', 'js', 'meta_title', 'meta_description', 'focus_keyword'])));
        if ($hit !== null) {
            $this->logSummary = "Refused input: {$hit}";
            $this->fail(422, 'refused', "Refused: the input looks like malicious code ({$hit}). Remove it and send again.");
        }
        $authorId = array_key_exists('author_id', $in) ? ((int) $in['author_id'] ?: null) : ($old['author_id'] ? (int) $old['author_id'] : null);
        if (array_key_exists('author_id', $in) && (!$authorId || !$this->author($authorId))) {
            $this->fail(422, 'invalid', 'author_id must be one of GET /api/v1/authors.');
        }
        if (!$authorId) {
            $warnings[] = 'This item has no author yet: send author_id (GET /api/v1/authors).';
        }
        $str = fn(string $k, int $max) => array_key_exists($k, $in) ? mb_substr(trim((string) $in[$k]), 0, $max) : (string) ($old[$k] ?? '');
        $title = $str('title', 255);
        if ($title === '') {
            $this->fail(422, 'invalid', 'title can not be empty.');
        }
        $parentId = array_key_exists('parent_id', $in) ? ((int) $in['parent_id'] ?: null) : ($old['parent_id'] ? (int) $old['parent_id'] : null);
        if ($parentId && (!ContentRepo::find($parentId) || ($id && ($parentId === $id || in_array($parentId, ContentRepo::descendantIds($id), true))))) {
            $this->fail(422, 'invalid', 'parent_id must be an existing page and not the item itself or one of its subpages.');
        }
        $slugIn = array_key_exists('slug', $in) ? (string) $in['slug'] : ($old['slug'] ?: $title);
        $slug = ContentRepo::uniqueSlug($cat, mb_substr(Slug::make($slugIn ?: $title) ?: 'untitled', 0, 190), $id, $parentId);
        $path = ContentRepo::buildPath($cat, $slug, $parentId);

        $status = array_key_exists('status', $in) ? (string) $in['status'] : (string) $old['status'];
        if (!in_array($status, ['draft', 'published'], true)) {
            $this->fail(422, 'invalid', 'status must be "draft" or "published".');
        }
        // Testing section: published at once, whatever the key's publish permission (the pages need the testing password).
        // Leaving it for a public section is a publication like any other: a draft until someone who may publishes it.
        $testing = !empty($cat['is_testing']);
        $wasTesting = $id && !empty(ContentRepo::category((int) $old['category_id'])['is_testing']);
        if ($testing && (!$id || (!$wasTesting && !array_key_exists('status', $in)))) {
            if ($status === 'draft' && array_key_exists('status', $in)) {
                $warnings[] = 'Content in the testing section is published at once (behind the testing password); status "draft" was ignored.';
            }
            $status = 'published';
        } elseif ($wasTesting && !$testing && !array_key_exists('status', $in)) {
            if ($status === 'published') {
                $warnings[] = 'Moved out of the testing section: saved as a draft, not public yet.' . ($this->key['can_publish'] ? ' Send status "published" to publish it.' : ' A person publishes it in the admin.');
            }
            $status = 'draft';
        }
        if (!$testing && !$this->key['can_publish'] && ($status !== $old['status'] || ($wasTesting && $status === 'published')) && !($wasTesting && $status === 'draft')) {
            $this->fail(403, 'forbidden', 'Your key may not publish or unpublish. Save as "draft"; a person publishes it in the admin.');
        }

        // CSS is cleaned and applies right away. JavaScript runs in every visitor's browser, so new or changed JS waits for a
        // person (pending_js) and so does publishing an item that carries such JS; removing JS is safe and applies at once.
        $css = (string) ($old['css'] ?? '');
        if (array_key_exists('css', $in)) {
            [$css, $cssRemoved] = CodeGuard::css(str_replace("\r\n", "\n", (string) $in['css']));
            if ($cssRemoved) $warnings[] = 'Removed from css: ' . implode(', ', $cssRemoved) . '.';
            if (trim($css) !== '') $warnings[] = 'Page CSS applies to this page only. Prefer design-system components; use css only for what they can not do.';
        }
        $js = (string) ($old['js'] ?? '');
        $pendingJs = $old['pending_js'] ?? null;
        $newPending = false;
        // Testing section: the person's yes in the chat (confirm_code) is enough for new CSS and JS; nothing is saved without it.
        $confirmable = $testing && !$review;
        if ($confirmable) {
            $newCode = array_filter([
                'css' => array_key_exists('css', $in) && trim($css) !== '' && $css !== (string) ($old['css'] ?? ''),
                'js' => array_key_exists('js', $in) && trim((string) $in['js']) !== '' && str_replace("\r\n", "\n", (string) $in['js']) !== $js,
            ]);
            if ($newCode && !filter_var($in['confirm_code'] ?? false, FILTER_VALIDATE_BOOL)) {
                $flags = isset($newCode['js']) ? CodeGuard::jsFlags((string) $in['js']) : [];
                $this->fail(422, 'confirm_code', 'Nothing was saved yet: this test has new page code (' . implode(' and ', array_keys($newCode)) . '). Tell the person in plain words what it does'
                    . ($flags ? ', including: ' . implode('; ', $flags) : '') . '. When they say yes, send the same request again with "confirm_code": true.');
            }
        }
        if (array_key_exists('js', $in)) {
            $inJs = str_replace("\r\n", "\n", (string) $in['js']);
            if (trim($inJs) === '') {
                [$js, $pendingJs] = ['', null];
            } elseif ($confirmable) {
                [$js, $pendingJs] = [$inJs, null]; // confirmed above (or unchanged)
            } elseif ($inJs === $js) {
                $pendingJs = null;
            } elseif ($inJs !== $pendingJs) {
                [$pendingJs, $newPending] = [$inJs, true];
            }
        }
        // Test code was only confirmed in a chat: outside the testing section it runs again only after an administrator approves it.
        if ($wasTesting && !$testing && !$review && trim($js) !== '') {
            [$js, $pendingJs, $newPending] = ['', $pendingJs ?? $js, true];
        }
        // An earlier "publish when approved" stays until the JS is gone or the assistant explicitly asks for a draft.
        $pendingPublish = $pendingJs !== null && (int) ($old['pending_publish'] ?? 0) === 1 && ($in['status'] ?? null) !== 'draft';
        if ($testing) {
            $pendingPublish = false; // the page is published now, only its JavaScript waits
        } elseif ($pendingJs !== null && $status === 'published' && ($old['status'] !== 'published' || $wasTesting)) {
            $status = 'draft';
            $pendingPublish = true;
            $warnings[] = 'Not published yet: this item has JavaScript, which a person must approve first. It is published as soon as they approve it.';
        }
        if ($newPending) {
            $flags = CodeGuard::jsFlags($pendingJs);
            $warnings[] = 'JavaScript saved for approval: it runs only after a person approves it in the admin.' . ($flags ? ' The reviewer will be told it: ' . implode('; ', $flags) . '.' : '');
        }
        // Daily limit = publications by this key in 24 hours (drafts and the testing section are not counted).
        if ($status === 'published' && !$testing && ($old['status'] !== 'published' || $wasTesting)) {
            if ($this->key['daily_limit'] && ApiKeys::publishedToday((int) $this->key['id']) >= (int) $this->key['daily_limit']) {
                $this->fail(429, 'daily_limit', "Your key may publish at most {$this->key['daily_limit']} items in 24 hours. Save it as a draft (status \"draft\") or ask a person to publish it or raise the limit.");
            }
            $this->logPublished = true;
        }
        $publishedAt = null;
        if ($status === 'published') {
            $publishedAt = ($wasTesting && !$testing ? null : $old['published_at']) ?? gmdate('Y-m-d H:i:s');
            if (!empty($in['published_at'])) {
                try {
                    $publishedAt = (new \DateTimeImmutable((string) $in['published_at'], new \DateTimeZone(Settings::get('timezone') ?: 'UTC')))
                        ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                } catch (\Throwable) {
                    $this->fail(422, 'invalid', 'published_at must be a date like 2026-12-08T09:00:00+01:00.');
                }
            }
        }
        $featured = array_key_exists('featured_media_id', $in) ? ((int) $in['featured_media_id'] ?: null) : ($old['featured_media_id'] ? (int) $old['featured_media_id'] : null);
        if ($featured && (!($fm = MediaLibrary::find($featured)) || $fm['kind'] !== 'image')) {
            $this->fail(422, 'invalid', 'featured_media_id must be an image from the media library.');
        }

        $body = (string) ($old['body'] ?? '');
        if (array_key_exists('body', $in)) {
            [$body, $w] = $this->cleanBody((string) $in['body']);
            $warnings = [...$warnings, ...$w];
        }
        $fields = [
            'category_id' => (int) $cat['id'], 'parent_id' => $parentId, 'title' => $this->noEmDash($title, $warnings, 'title'), 'slug' => $slug, 'path' => $path,
            'excerpt' => $this->noEmDash($str('excerpt', 2000), $warnings, 'excerpt'), 'body' => $body, 'css' => $css, 'js' => $js, 'status' => $status,
            'author_id' => $authorId, 'pending_js' => $pendingJs, 'pending_publish' => (int) $pendingPublish,
            'pending_key_id' => $pendingJs === null ? null : ($newPending || ($pendingPublish && !(int) ($old['pending_publish'] ?? 0)) ? (int) $this->key['id'] : ($old['pending_key_id'] ?? (int) $this->key['id'])),
            'pending_at' => $pendingJs !== null ? ($newPending ? gmdate('Y-m-d H:i:s') : ($old['pending_at'] ?? gmdate('Y-m-d H:i:s'))) : null,
            'meta_title' => $this->noEmDash($str('meta_title', 255), $warnings, 'meta_title'),
            'meta_description' => $this->noEmDash($str('meta_description', 400), $warnings, 'meta_description'),
            'focus_keyword' => $str('focus_keyword', 120), 'featured_media_id' => $featured, 'published_at' => $publishedAt,
        ];
        $ml = mb_strlen($fields['meta_title']);
        $dl = mb_strlen($fields['meta_description']);
        if ($ml > 60) $warnings[] = "meta_title has {$ml} characters; keep it at 60 or fewer.";
        if ($dl && ($dl < 70 || $dl > 160)) $warnings[] = "meta_description has {$dl} characters; aim for 70-160.";
        if ($fields['excerpt'] === '' && !empty($cat['show_date'])) $warnings[] = 'Articles need an excerpt (shown in lists and when shared).';
        if (!$featured && !empty($cat['show_date'])) $warnings[] = 'Articles need a featured image (featured_media_id): choose one from the media library (instructions, section 5) or upload one.';
        return [$fields, $warnings];
    }

    /** Same safety as the admin editor for non-administrators, plus checks against the design rules. */
    private function cleanBody(string $html): array
    {
        $w = [];
        [$html, $removed] = HtmlGuard::clean($html);
        if ($removed) $w[] = 'Removed executable code: ' . implode(', ', array_unique($removed)) . '.';
        $n = 0;
        $html = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html, -1, $n) ?? $html;
        if ($n) $w[] = 'Removed <style> blocks: styling comes only from the global stylesheet.';
        $html = $this->noEmDash($html, $w, 'body');
        if (preg_match('/\sstyle\s*=/i', $html)) $w[] = 'Inline style="" attributes found: remove them and use components instead.';
        if (preg_match('/<h1\b/i', $html) && !str_contains($html, 'class="hero')) $w[] = 'The body contains an <h1>: the CMS already shows the title as H1. Start with <h2>.';
        $known = ApiGuide::knownClasses();
        preg_match_all('/\sclass\s*=\s*"([^"]*)"/i', $html, $m);
        $unknown = array_diff(array_unique(preg_split('/\s+/', implode(' ', $m[1]), -1, PREG_SPLIT_NO_EMPTY)), array_keys($known));
        if ($unknown) $w[] = 'Unknown classes (not in the design system): ' . implode(', ', array_slice($unknown, 0, 15)) . '.';
        if (preg_match_all('/<img\b[^>]*>/i', $html, $imgs)) {
            foreach ($imgs[0] as $img) {
                if (!str_contains($img, 'data-media-id=')) { $w[] = 'Every <img> must come from the media library (src="/uploads/…" and data-media-id). Upload with POST /api/v1/media.'; break; }
            }
        }
        if (preg_match('#<a\b[^>]*href="https?://(?!(www\.)?inc\.si)[^"]*"(?![^>]*target="_blank")[^>]*>#i', $html)) $w[] = 'External links need target="_blank" rel="noopener".';
        if (preg_match('/\b(INC\+|CORE strategij|strategija CORE)/u', $html)) $w[] = 'Strategy names (INC+, CORE) are not allowed on inc.si. Remove them.';
        return [$html, $w];
    }

    private function noEmDash(string $s, array &$w, string $field): string
    {
        if (str_contains($s, "\u{2014}")) {
            $w[] = "Replaced em dashes in {$field} with \"-\" (house rule).";
            return str_replace("\u{2014}", '-', $s);
        }
        return $s;
    }

    private function ownContent(int $id): array
    {
        $c = ContentRepo::find($id);
        $cat = $c ? ContentRepo::category((int) $c['category_id']) : null;
        if (!$c || !$cat || !in_array($cat['slug'], ApiKeys::categories($this->key), true)
            || ($c['status'] !== 'published' && !ApiKeys::mayEdit($this->key, $c, $cat['slug']))) {
            $this->fail(404, 'not_found', "No article or page with id {$id} that your key may see.");
        }
        return $c;
    }

    private function category(mixed $v): ?array
    {
        foreach (ApiGuide::categories() as $c) {
            if (!in_array($c['slug'], ApiKeys::categories($this->key), true)) {
                continue;
            }
            if ((string) $v === $c['slug'] || (is_numeric($v) && (int) $v === (int) $c['id'])) {
                return ContentRepo::category((int) $c['id']);
            }
        }
        return null;
    }

    private function contentOut(array $c): array
    {
        $cat = ContentRepo::category((int) $c['category_id']);
        return [
            'id' => (int) $c['id'], 'category' => $cat['slug'] ?? null, 'title' => $c['title'], 'slug' => $c['slug'], 'path' => $c['path'],
            'parent_id' => $c['parent_id'] ? (int) $c['parent_id'] : null, 'status' => $c['status'], 'excerpt' => $c['excerpt'], 'body' => $c['body'],
            'meta_title' => $c['meta_title'], 'meta_description' => $c['meta_description'], 'focus_keyword' => $c['focus_keyword'],
            'featured_media_id' => $c['featured_media_id'] ? (int) $c['featured_media_id'] : null,
            'author_id' => $c['author_id'] ? (int) $c['author_id'] : null, 'css' => (string) $c['css'], 'js' => (string) $c['js'],
            'awaiting_approval' => $c['pending_js'] !== null || $c['pending_changes'] !== null ? array_filter([
                'js' => $c['pending_js'], 'publish_when_approved' => $c['pending_js'] !== null ? (bool) $c['pending_publish'] : null,
                'changes' => $c['pending_changes'] !== null ? (json_decode((string) $c['pending_changes'], true)['fields'] ?? null) : null,
                'since' => ($c['pending_at'] ?: (json_decode((string) $c['pending_changes'], true)['at'] ?? null)) . 'Z',
            ], fn($v) => $v !== null) : null,
            'published_at' => $c['published_at'], 'updated_at' => $c['updated_at'],
            // published with a future date = scheduled: it goes live by itself at published_at (UTC).
            'scheduled' => $c['status'] === 'published' && $c['published_at'] && $c['published_at'] > gmdate('Y-m-d H:i:s'),
            'url' => $this->baseUrl() . $c['path'] . match (true) {
                $c['status'] !== 'published' => ' (draft: not public yet)',
                $c['published_at'] && $c['published_at'] > gmdate('Y-m-d H:i:s') => ' (scheduled: public from ' . $c['published_at'] . ' UTC)',
                !empty($cat['is_testing']) => ' (opens only with the testing password)',
                default => '',
            },
            'password_protected' => !empty($cat['is_testing']),
            'edit_url' => $this->baseUrl() . Config::get('app.admin_path') . '/content/' . (int) $c['id'] . '/edit/',
        ];
    }

    private function listAuthors(): void
    {
        $q = Database::connection()->prepare(
            "SELECT u.id, u.name, u.job_title, u.is_organization, c.path FROM users u
             LEFT JOIN content c ON c.id = u.profile_content_id AND c.status = 'published' WHERE (? = 0 OR u.id = ?) ORDER BY u.is_organization, u.name"
        );
        $q->execute([(int) $this->key['author_id'], (int) $this->key['author_id']]);
        $rows = $q->fetchAll();
        $this->out(['authors' => array_map(fn($u) => ['id' => (int) $u['id'], 'name' => $u['name'] ?: 'Uporabnik #' . $u['id'], 'job_title' => $u['job_title'],
            'is_company' => (bool) $u['is_organization'], 'profile_url' => $u['path'] ? $this->baseUrl() . $u['path'] : null], $rows),
            'how_to_use' => $this->key['author_id'] ? 'The author is fixed for your key: everything you write is published under this author.'
                : 'Every publication needs an author: send author_id when creating (and to change it). Ask the person who the author is if it is not clear.']);
    }

    private function author(int $id): bool
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
        $s->execute([$id]);
        return (int) $s->fetchColumn() > 0;
    }

    private function categoryOut(array $c): array
    {
        return ['id' => (int) $c['id'], 'slug' => $c['slug'], 'name' => $c['name'], 'url_prefix' => $c['url_prefix'] !== '' ? '/' . $c['url_prefix'] . '/' : '/',
                'hidden_from_search' => (bool) $c['noindex'], 'password_protected' => (bool) $c['is_testing'], 'shows_date' => (bool) $c['show_date']];
    }

    // ---- Media -------------------------------------------------------------------

    private function listMedia(): void
    {
        $where = ['1=1'];
        $args = [];
        if (in_array($k = (string) ($_GET['kind'] ?? ''), ['image', 'document', 'video'], true)) { $where[] = 'kind = ?'; $args[] = $k; }
        if (($c = trim((string) ($_GET['category'] ?? ''))) !== '') { $where[] = 'category_id = (SELECT id FROM media_categories WHERE slug = ? OR name = ? LIMIT 1)'; array_push($args, mb_strtolower($c), $c); }
        if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') { $where[] = '(original_name LIKE ? OR alt LIKE ? OR title LIKE ? OR path LIKE ?)'; array_push($args, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%"); }
        $per = max(1, min(50, (int) ($_GET['per_page'] ?? 20)));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $w = implode(' AND ', $where);
        $db = Database::connection();
        $cnt = $db->prepare("SELECT COUNT(*) FROM media WHERE {$w}");
        $cnt->execute($args);
        $s = $db->prepare("SELECT * FROM media WHERE {$w} ORDER BY id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per));
        $s->execute($args);
        $this->out(['total' => (int) $cnt->fetchColumn(), 'page' => $page, 'per_page' => $per, 'items' => array_map(fn($m) => $this->mediaOut($m), $s->fetchAll())]);
    }

    private function showMedia(int $id): void
    {
        $m = MediaLibrary::find($id) ?? $this->fail(404, 'not_found', "No media with id {$id}.");
        $this->out(['item' => $this->mediaOut($m)]);
    }

    private function uploadMedia(): void
    {
        $tmp = null;
        $alt = $title = '';
        if (!empty($_FILES['file'])) {
            $f = $_FILES['file'];
            if (($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
                $this->fail(422, 'invalid', 'Upload failed (error ' . ($f['error'] ?? '?') . ').');
            }
            $name = (string) $f['name'];
            $tmp = tempnam(sys_get_temp_dir(), 'api');
            move_uploaded_file($f['tmp_name'], $tmp);
            [$alt, $title] = [(string) ($_POST['alt'] ?? ''), (string) ($_POST['title'] ?? '')];
        } else {
            $in = $this->body();
            $name = basename((string) ($in['filename'] ?? ''));
            // A file from the chat: ChatGPT Actions send openaiFileIdRefs [{name, mime_type, download_link}], others a public https url.
            $ref = is_array($in['openaiFileIdRefs'][0] ?? null) ? $in['openaiFileIdRefs'][0] : null;
            $url = (string) ($ref['download_link'] ?? $in['url'] ?? '');
            if ($url !== '' && empty($in['data_base64'])) {
                [$data, $err, $remoteName] = \App\Cms\RemoteFile::fetch($url, self::MAX_UPLOAD);
                if ($data === null) {
                    $this->fail(422, 'invalid', "Could not download the file: {$err}");
                }
                $name = $name !== '' ? $name : basename((string) ($ref['name'] ?? $remoteName));
            } else {
                $data = base64_decode(preg_replace('#^data:[\w/+.-]+;base64,#', '', (string) ($in['data_base64'] ?? '')), true);
            }
            if ($name === '' || $data === false || $data === '') {
                $this->fail(422, 'invalid', 'Send multipart/form-data with "file", or JSON {"filename": "slika.jpg", "url": "https://…"} or {"filename": "slika.jpg", "data_base64": "…"}, plus "alt".');
            }
            if (strlen($data) > self::MAX_UPLOAD) {
                $this->fail(413, 'too_large', 'Files may be at most 20 MB.');
            }
            $tmp = tempnam(sys_get_temp_dir(), 'api');
            file_put_contents($tmp, $data);
            [$alt, $title] = [(string) ($in['alt'] ?? ''), (string) ($in['title'] ?? '')];
        }
        $warnings = [];
        if (($hit = CodeGuard::fields(['filename' => $name, 'alt' => $alt, 'title' => $title])) !== null) {
            @unlink($tmp);
            $this->logSummary = "Refused input: {$hit}";
            $this->fail(422, 'refused', "Refused: the input looks like malicious code ({$hit}).");
        }
        $alt = $this->noEmDash(mb_substr(trim($alt), 0, 255), $warnings, 'alt');
        [$id, $err] = MediaLibrary::import($tmp, $name, $alt);
        @unlink($tmp);
        if (!$id) {
            $this->fail(422, 'invalid', (string) $err);
        }
        if (trim($title) !== '') {
            Database::connection()->prepare('UPDATE media SET title = ? WHERE id = ?')->execute([mb_substr(trim($title), 0, 255), $id]);
        }
        $m = MediaLibrary::find($id);
        if ($m['kind'] === 'image' && $alt === '') {
            $warnings[] = 'No alt text: add one with PATCH /api/v1/media/' . $id . ' {"alt": "…"} (Slovenian, describes the image).';
        }
        $this->logMedia = $id;
        $this->logSummary = "Uploaded {$m['path']}";
        $this->out(['item' => $this->mediaOut($m), 'warnings' => $warnings], 201);
    }

    private function updateMedia(int $id): void
    {
        $m = MediaLibrary::find($id) ?? $this->fail(404, 'not_found', "No media with id {$id}.");
        $in = $this->body();
        $w = [];
        if (($hit = CodeGuard::fields(array_intersect_key($in, ['alt' => 1, 'title' => 1]))) !== null) {
            $this->logSummary = "Refused input: {$hit}";
            $this->fail(422, 'refused', "Refused: the input looks like malicious code ({$hit}).");
        }
        $alt = array_key_exists('alt', $in) ? $this->noEmDash(mb_substr(trim((string) $in['alt']), 0, 255), $w, 'alt') : $m['alt'];
        $title = array_key_exists('title', $in) ? mb_substr(trim((string) $in['title']), 0, 255) : $m['title'];
        Database::connection()->prepare('UPDATE media SET alt = ?, title = ? WHERE id = ?')->execute([$alt, $title, $id]);
        $this->logMedia = $id;
        $this->logSummary = "Updated alt/title of {$m['path']}";
        $this->out(['item' => $this->mediaOut(MediaLibrary::find($id)), 'warnings' => $w]);
    }

    /** Media category slug (stock, ikone, ...) or null. */
    private function mediaCategory(mixed $id): ?string
    {
        static $map = null;
        $map ??= Database::connection()->query('SELECT id, slug FROM media_categories')->fetchAll(\PDO::FETCH_KEY_PAIR);
        return $id !== null ? ($map[(int) $id] ?? null) : null;
    }

    private function mediaOut(array $m): array
    {
        $out = ['id' => (int) $m['id'], 'kind' => $m['kind'], 'mime' => $m['mime'], 'path' => $m['path'], 'url' => $this->baseUrl() . $m['path'],
                'alt' => $m['alt'], 'title' => $m['title'], 'width' => $m['width'] ? (int) $m['width'] : null, 'height' => $m['height'] ? (int) $m['height'] : null,
                'size' => (int) $m['size'], 'category' => $this->mediaCategory($m['category_id'] ?? null)];
        if ($m['kind'] === 'image') {
            $alt = htmlspecialchars((string) $m['alt'], ENT_QUOTES);
            $out['html'] = "<img src=\"{$m['path']}\" alt=\"{$alt}\" data-media-id=\"{$m['id']}\" width=\"{$m['width']}\" height=\"{$m['height']}\" loading=\"lazy\">";
        } elseif ($m['kind'] === 'document') {
            $out['html'] = '<ul class="downloads"><li><a href="' . $m['path'] . '">' . htmlspecialchars(pathinfo((string) $m['original_name'], PATHINFO_FILENAME)) . ' <span class="file-meta">PDF · ' . \App\Core\Format::bytes((int) $m['size']) . '</span></a></li></ul>';
        }
        return $out;
    }

    // ---- Forms ---------------------------------------------------------------------

    /** Forms on the site (form_key = data-form in the page HTML). Follow-up e-mails are run by the central lead system. */
    private function listForms(): void
    {
        $rows = Database::connection()->query('SELECT form_key, name, lead_system, thankyou_enabled FROM forms ORDER BY name')->fetchAll();
        $this->out(['forms' => array_map(fn($r) => ['form_key' => $r['form_key'], 'name' => \App\Cms\Forms::label((string) $r['name']),
            'flow' => $flow = \App\Cms\Forms::flow($r),
            'sent_to_lead_system' => $flow === \App\Cms\Forms::FLOW_MAKE, 'thank_you_email' => $flow === \App\Cms\Forms::FLOW_EMAIL], $rows)]);
    }

    // ---- Plumbing ----------------------------------------------------------------

    private function keyOut(): array
    {
        return ['name' => $this->key['name'], 'public_id' => $this->key['public_id'], 'status' => ApiKeys::state($this->key),
                'expires_at' => $this->key['expires_at'] ? $this->key['expires_at'] . 'Z' : null, 'can_publish' => (bool) $this->key['can_publish'],
                'permissions' => ApiKeys::describe($this->key)];
    }

    private function body(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '' && $_POST) {
            return $_POST;
        }
        $d = json_decode($raw, true);
        if (!is_array($d)) {
            $this->fail(400, 'bad_json', 'Send a JSON object with Content-Type: application/json.');
        }
        return $d;
    }

    private function baseUrl(): string
    {
        $u = rtrim((string) Settings::get('site_url'), '/');
        if ($u === '' || Config::get('app.debug')) {
            $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            $u = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        return $u;
    }

    private function out(array $data, int $code = 200): never
    {
        if (isset($this->key)) {
            $this->log($code);
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    private function fail(int $code, string $type, string $message): never
    {
        $this->logSummary ??= mb_substr($message, 0, 255);
        $this->out(['error' => ['code' => $type, 'message' => $message]], $code);
    }

    private function log(int $status): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        Database::connection()->prepare(
            'INSERT INTO api_log (key_id, method, path, status, published, content_id, media_id, automation_id, summary, before_json, ip, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?, UTC_TIMESTAMP())'
        )->execute([$this->key['id'], substr($_SERVER['REQUEST_METHOD'] ?? 'GET', 0, 8), mb_substr($path, 0, 255), $status, (int) ($this->logPublished && $status < 300),
                    $this->logContent, $this->logMedia, $this->logAutomation, $this->logSummary ? mb_substr($this->logSummary, 0, 255) : null, $this->logBefore,
                    mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    }
}
