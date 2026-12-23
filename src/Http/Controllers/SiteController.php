<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Authors;
use App\Cms\MarketData;
use App\Cms\MediaLibrary;
use App\Cms\PageAssets;
use App\Cms\TestingAccess;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Icons;
use App\Core\NotFoundLogger;
use App\Core\Redirects;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Slug;
use App\Core\View;

/**
 * Public front end. Views: page, article (categories with show_date), listing (category index), error.
 * Components and rules: design/design-system.html.
 */
final class SiteController
{
    private array $s;

    /** All articles (every category that shows dates: Novice, Izobraževalno) on one page, filter ?vrsta={prefix}. */
    public const POSTS_PATH = '/objave';

    /** Site search (App\Cms\Search), ?q=; never indexed. */
    public const SEARCH_PATH = '/iskanje';

    public function handle(string $method, string $path): void
    {
        $this->s = Settings::all();
        $homeId = (int) $this->s['homepage_content_id'];

        if ($path === '/') {
            $item = $homeId ? $this->findContent('id', $homeId) : null;
            $item ? $this->renderContent($item, true) : $this->renderError(404, true);
            return;
        }

        $clean = Redirects::normalize($path);
        if ($method === 'GET' && $clean !== $path && ($clean === self::POSTS_PATH || $clean === self::SEARCH_PATH || $this->findContent('path', $clean) || $this->findCategory($clean))) {
            Response::redirect($clean . $this->query(), 301); // drop trailing slash
        }

        if ($item = $this->findContent('path', $clean)) {
            if ((int) $item['id'] === $homeId) {
                Response::redirect('/', 301); // homepage has one URL: "/"
            }
            if (!empty($item['is_testing']) && $this->testingLocked($method, $clean)) {
                return;
            }
            // Test JavaScript is confirmed in a chat, not reviewed: for anyone with an admin session the page runs in a sandbox
            // (like the editor preview), so its code can't act in the admin on their behalf.
            if (!empty($item['is_testing']) && trim((string) ($item['js'] ?? '')) !== '' && !empty($_COOKIE['inc_admin'])) {
                header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox', false);
            }
            $this->renderContent($item, false);
            return;
        }

        if ($cat = $this->findCategory($clean)) {
            if (!empty($cat['is_testing']) && $this->testingLocked($method, $clean)) {
                return;
            }
            $this->renderListing($cat);
            return;
        }

        if ($clean === self::POSTS_PATH && $method === 'GET') {
            $this->renderPosts();
            return;
        }

        if ($clean === self::SEARCH_PATH && $method === 'GET') {
            $this->renderSearch();
            return;
        }

        $q = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        $redirect = ($q ? Redirects::find($clean . '?' . $q) : null) ?? Redirects::find($clean);
        if ($redirect) {
            Redirects::hit((int) $redirect['id']);
            if ((int) $redirect['status_code'] === 410) {
                $this->renderError(410);
                return;
            }
            Response::redirect($redirect['target_url'], (int) $redirect['status_code']);
        }

        if (NotFoundLogger::isGone($path)) {
            $this->renderError(410);
            return;
        }
        NotFoundLogger::log($path);
        $this->renderError(404);
    }

    /**
     * Testing section (categories.is_testing): asks for the password from Settings → General, on every URL of the section.
     * The page shows nothing about the content behind it (no title, no description). @return bool true = locked, form sent
     */
    private function testingLocked(string $method, string $path): bool
    {
        header('Cache-Control: private, no-store'); // neither the form nor the content may stay in a shared cache
        $error = null;
        if ($method === 'POST' && is_string($_POST[TestingAccess::FIELD] ?? null)) {
            $error = TestingAccess::attempt($_POST[TestingAccess::FIELD]);
            if ($error === null) {
                Response::redirect($path, 303);
            }
        }
        if (TestingAccess::granted()) {
            return false;
        }
        $this->message('Zaščitena vsebina',
            '<p>Ta stran je namenjena testiranju. Za ogled vpišite geslo.</p>'
            . '<form class="form form--narrow" method="post" action="' . View::e($path) . '">'
            . '<label class="form-field"><span class="label">Geslo</span><input type="password" name="' . TestingAccess::FIELD . '" autocomplete="current-password" required autofocus'
            . ($error !== null ? ' aria-invalid="true" aria-describedby="geslo-err">' . '<span class="form-error" id="geslo-err">' . View::e($error) . '</span>' : '>')
            . '</label><div class="form-actions"><button type="submit" class="btn btn-primary">Odpri stran</button></div></form>', 403);
        return true;
    }

    // ------------------------------------------------------------------ lookups

    private function query(): string
    {
        $q = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        return $q ? "?{$q}" : '';
    }

    private function findContent(string $by, int|string $value): ?array
    {
        $col = $by === 'id' ? 'c.id' : 'c.path';
        $s = Database::connection()->prepare(
            "SELECT c.*, cat.name AS category_name, cat.slug AS category_slug, cat.url_prefix, cat.noindex AS cat_noindex, cat.show_date, cat.is_testing,
                    u.name AS author_name, u.job_title AS author_title, u.bio AS author_bio, u.is_organization AS author_is_org,
                    u.contact_enabled AS author_contact_enabled, u.contact AS author_contact,
                    am.path AS author_image, IF(ap.status = 'published' AND ap.published_at <= UTC_TIMESTAMP(), ap.path, NULL) AS author_url
             FROM content c JOIN categories cat ON cat.id = c.category_id LEFT JOIN users u ON u.id = c.author_id
             LEFT JOIN media am ON am.id = u.avatar_media_id LEFT JOIN content ap ON ap.id = u.profile_content_id
             WHERE {$col} = ? LIMIT 1"
        );
        $s->execute([$value]);
        $item = $s->fetch();
        if (!$item) {
            return null;
        }
        if ($item['status'] === 'published' && (!$item['published_at'] || $item['published_at'] <= gmdate('Y-m-d H:i:s'))) {
            return $item;
        }
        Session::start(); // drafts / scheduled: preview for signed-in staff only
        return Auth::check() ? $item + ['_preview' => true] : null;
    }

    /** A category with a URL prefix has an index page at /prefix (e.g. /novice). */
    private function findCategory(string $path): ?array
    {
        $prefix = trim($path, '/');
        if ($prefix === '') {
            return null;
        }
        $s = Database::connection()->prepare('SELECT * FROM categories WHERE url_prefix = ? LIMIT 1');
        $s->execute([$prefix]);
        return $s->fetch() ?: null;
    }

    // ------------------------------------------------------------------ views

    /**
     * Admin preview of unsaved editor content (shown in a sandboxed iframe): $item is the content row with the
     * editor's values merged in; page CSS/JS are inlined because they aren't saved yet.
     */
    public function preview(array $item): void
    {
        $this->s = Settings::all();
        $this->renderContent($item + ['_preview' => true], (int) $item['id'] > 0 && (int) $item['id'] === (int) $this->s['homepage_content_id'], true);
    }

    private function renderContent(array $item, bool $isHome, bool $inlineAssets = false): void
    {
        $s = $this->s;
        $isArticle = (bool) $item['show_date'];
        $noindex = $s['discourage_indexing'] === '1' || !empty($item['_preview']) || !empty($item['is_testing'])
            || $item['robots'] === 'noindex' || ($item['robots'] === 'inherit' && $item['cat_noindex']);
        $canonical = $item['canonical_url'] ?: $this->url($isHome ? '/' : $item['path']);

        $body = Icons::expand(MediaLibrary::applyAltText(\App\Cms\Datasets::expand(MarketData::expand($this->expandPosts($this->expandBlocks((string) $item['body']))))));
        $body = $this->prepareForms($body, $isHome ? '/' : $item['path']);
        [$body, $headings] = $this->anchorHeadings($body);
        $featured = $item['featured_media_id'] ? MediaLibrary::find((int) $item['featured_media_id']) : null;

        $crumbs = [['Domov', '/']];
        $ancestors = empty($item['id']) ? [] : \App\Cms\ContentRepo::ancestors((int) $item['id']);
        if ($ancestors) {
            foreach ($ancestors as $a) { // a subpage sits under its parents, not under its category; drafts are skipped
                if ($a['status'] === 'published') $crumbs[] = [$a['title'], $a['path']];
            }
        } elseif ($item['url_prefix'] !== '') {
            $crumbs[] = [$item['category_name'], '/' . $item['url_prefix']];
        }
        $crumbs[] = [$item['title'], null];

        $profile = empty($item['id']) ? null : Authors::forProfile((int) $item['id']);
        $authored = ['posts' => [], 'page' => 1, 'pages' => 1];
        if ($profile) {
            $authored = $this->authoredBy((int) $profile['id'], (int) $item['id']);
            if ($authored === null) {
                $this->renderError(404);
                return;
            }
        }

        $related = [];
        if ($isArticle) {
            $r = Database::connection()->prepare(
                "SELECT c.title, c.path, c.excerpt, c.published_at, c.body, m.path AS image, m.alt AS image_alt
                 FROM content c LEFT JOIN media m ON m.id = c.featured_media_id
                 WHERE c.category_id = ? AND c.status = 'published' AND c.id <> ? AND c.published_at <= UTC_TIMESTAMP()
                 ORDER BY c.published_at DESC LIMIT 3"
            );
            $r->execute([$item['category_id'], $item['id']]);
            $related = $r->fetchAll();
        }

        $this->output('site/' . ($profile ? 'author' : ($isArticle ? 'article' : 'page')), [
            'title' => $item['meta_title'] ?: $this->titleFor($item['title']),
            'ogTitle' => $item['meta_title'] ?: $item['title'],
            'description' => $item['meta_description'] ?: ($item['excerpt'] ?: $s['default_meta_description']),
            'canonical' => $canonical,
            'noindex' => $noindex,
            'ogType' => $isArticle ? 'article' : 'website',
            'ogImage' => $featured,
            'updated' => $item['updated_at'],
            'item' => $item,
            'isHome' => $isHome,
            'body' => $body,
            'heroH1' => (bool) preg_match('/<h1[\s>]/i', $body), // a .hero in the body carries the H1
            'toc' => $isArticle && count($headings) >= 3 ? $headings : [],
            'readingTime' => max(1, (int) round(str_word_count(strip_tags($body)) / 200)),
            'featured' => $featured,
            'crumbs' => $isHome ? [] : $crumbs,
            'crumbsInArticle' => $isArticle && !$profile, // article.php prints them over the article column
            'related' => $related,
            'aside' => $isArticle && !$profile ? $this->articleAside($item['path']) : '',
            'author' => $profile,
            'authored' => $authored,
            'jsonld' => $this->jsonLd($item, $canonical, $crumbs, $featured, $body, $isHome, $profile),
            'pageId' => (int) $item['id'],
            'pageAssets' => $this->pageAssets($item, $inlineAssets),
        ]);
    }

    /** Page CSS (scoped) and JS from the code editor: cached files, or inline code for the preview. */
    private function pageAssets(array $item, bool $inline): array
    {
        $css = (string) ($item['css'] ?? '');
        $js = (string) ($item['js'] ?? '');
        if ($inline) {
            return [
                'cssInline' => trim($css) === '' ? null : str_ireplace('</style', '<\/style', PageAssets::scopeCss($css, PageAssets::scope((int) $item['id']))),
                'jsInline'  => trim($js) === '' ? null : $js,
            ];
        }
        return PageAssets::urls((int) $item['id'], $css, $js);
    }

    /** Published articles by a user, paginated with ?stran (null = page out of range). */
    private function authoredBy(int $userId, int $profileId): ?array
    {
        $db = Database::connection();
        $per = max(1, (int) $this->s['posts_per_page']);
        $page = max(1, (int) ($_GET['stran'] ?? 1));
        $where = "c.author_id = ? AND c.id <> ? AND c.status = 'published' AND c.published_at <= UTC_TIMESTAMP() AND cat.show_date = 1 AND cat.is_testing = 0";
        $count = $db->prepare("SELECT COUNT(*) FROM content c JOIN categories cat ON cat.id = c.category_id WHERE {$where}");
        $count->execute([$userId, $profileId]);
        $pages = max(1, (int) ceil((int) $count->fetchColumn() / $per));
        if ($page > $pages) {
            return null;
        }
        $off = ($page - 1) * $per;
        $q = $db->prepare(
            "SELECT c.title, c.path, c.excerpt, c.published_at, c.body, m.path AS image, m.alt AS image_alt
             FROM content c JOIN categories cat ON cat.id = c.category_id LEFT JOIN media m ON m.id = c.featured_media_id
             WHERE {$where} ORDER BY c.published_at DESC LIMIT {$per} OFFSET {$off}"
        );
        $q->execute([$userId, $profileId]);
        return ['posts' => $q->fetchAll(), 'page' => $page, 'pages' => $pages];
    }

    private function renderListing(array $cat): void
    {
        if ($cat['slug'] === Authors::CATEGORY_SLUG) {
            $this->renderAuthors($cat);
            return;
        }
        $db = Database::connection();
        $per = max(1, (int) ($cat['per_page'] ?: $this->s['posts_per_page']));
        $page = max(1, (int) ($_GET['stran'] ?? 1));
        $count = $db->prepare("SELECT COUNT(*) FROM content WHERE category_id = ? AND status = 'published' AND published_at <= UTC_TIMESTAMP()");
        $count->execute([$cat['id']]);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $per));
        if ($page > $pages) {
            $this->renderError(404);
            return;
        }
        $off = ($page - 1) * $per;
        $q = $db->prepare(
            "SELECT c.title, c.path, c.excerpt, c.published_at, c.body, m.path AS image, m.alt AS image_alt
             FROM content c LEFT JOIN media m ON m.id = c.featured_media_id
             WHERE c.category_id = ? AND c.status = 'published' AND c.published_at <= UTC_TIMESTAMP()
             ORDER BY c.published_at DESC LIMIT {$per} OFFSET {$off}"
        );
        $q->execute([$cat['id']]);
        $base = '/' . $cat['url_prefix'];
        $canonical = $this->url($base) . ($page > 1 ? "?stran={$page}" : '');
        $crumbs = [['Domov', '/'], [$cat['name'], null]];

        $this->output('site/listing', [
            'title' => $this->titleFor($cat['name'] . ($page > 1 ? " | stran {$page}" : '')),
            'ogTitle' => $cat['name'],
            'description' => $cat['description'] ?: $this->s['default_meta_description'],
            'canonical' => $canonical,
            'noindex' => $this->s['discourage_indexing'] === '1' || $cat['noindex'] || $cat['is_testing'],
            'ogType' => 'website',
            'ogImage' => null,
            'updated' => null,
            'category' => $cat,
            'posts' => $q->fetchAll(),
            'page' => $page,
            'pages' => $pages,
            'base' => $base,
            'crumbs' => $crumbs,
            'jsonld' => $this->graph([
                $this->webPage($canonical, $cat['name'], 'CollectionPage'),
                $this->breadcrumbList($crumbs, $canonical),
            ]),
        ]);
    }

    /** /objave: newest articles from all article categories; ?vrsta=novice narrows to one category. */
    private function renderSearch(): void
    {
        $q = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) (is_string($_GET['q'] ?? null) ? $_GET['q'] : '')) ?? '', 0, \App\Cms\Search::MAX_QUERY));
        $all = $q !== '' ? \App\Cms\Search::run($q) : [];
        $per = 10;
        $pages = max(1, (int) ceil(count($all) / $per));
        $page = min($pages, max(1, (int) ($_GET['stran'] ?? 1)));
        if ($page === 1 && empty($_GET['stran'])) {
            \App\Cms\Search::log($q, count($all)); // Statistics → Searches
        }
        $crumbs = [['Domov', '/'], ['Iskanje', null]];
        $canonical = $this->url(self::SEARCH_PATH);
        $this->output('site/search', [
            'title' => $this->titleFor($q !== '' ? "Iskanje: {$q}" : 'Iskanje'),
            'ogTitle' => 'Iskanje',
            'description' => 'Iskanje po člankih, novicah in straneh Inc.si.',
            'canonical' => $canonical,
            'noindex' => true, // result pages are thin, endless duplicates
            'ogType' => 'website',
            'ogImage' => null,
            'updated' => null,
            'query' => $q,
            'total' => count($all),
            'results' => array_slice($all, ($page - 1) * $per, $per),
            'page' => $page,
            'pages' => $pages,
            'base' => self::SEARCH_PATH . '?q=' . rawurlencode($q),
            'crumbs' => $crumbs,
            'jsonld' => $this->graph([$this->webPage($canonical, 'Iskanje', 'SearchResultsPage'), $this->breadcrumbList($crumbs, $canonical)]),
        ]);
    }

    private function renderPosts(): void
    {
        $db = Database::connection();
        $cats = $db->query("SELECT id, name, url_prefix FROM categories WHERE show_date = 1 AND is_testing = 0 AND url_prefix <> '' ORDER BY sort_order, name")->fetchAll();
        $type = (string) ($_GET['vrsta'] ?? '');
        $sel = null;
        foreach ($cats as $c) {
            if ($c['url_prefix'] === $type) { $sel = $c; }
        }
        if ($type !== '' && !$sel) {
            Response::redirect(self::POSTS_PATH, 301);
        }
        $ids = $sel ? [(int) $sel['id']] : array_map(fn($c) => (int) $c['id'], $cats);
        if (!$ids) {
            $this->renderError(404);
            return;
        }
        $in = implode(',', $ids);
        $per = max(1, (int) $this->s['posts_per_page']);
        $page = max(1, (int) ($_GET['stran'] ?? 1));
        $total = (int) $db->query("SELECT COUNT(*) FROM content WHERE category_id IN ({$in}) AND status = 'published' AND published_at <= UTC_TIMESTAMP()")->fetchColumn();
        $pages = max(1, (int) ceil($total / $per));
        if ($page > $pages) {
            $this->renderError(404);
            return;
        }
        $off = ($page - 1) * $per;
        $posts = $db->query(
            "SELECT c.title, c.path, c.excerpt, c.published_at, c.body, m.path AS image, m.alt AS image_alt, cat.name AS category_name
             FROM content c JOIN categories cat ON cat.id = c.category_id LEFT JOIN media m ON m.id = c.featured_media_id
             WHERE c.category_id IN ({$in}) AND c.status = 'published' AND c.published_at <= UTC_TIMESTAMP()
             ORDER BY c.published_at DESC LIMIT {$per} OFFSET {$off}"
        )->fetchAll();
        $base = self::POSTS_PATH . ($sel ? '?vrsta=' . rawurlencode($sel['url_prefix']) : '');
        $canonical = $this->url($base) . ($page > 1 ? ($sel ? '&' : '?') . "stran={$page}" : '');
        $name = 'Objave';
        $crumbs = $sel ? [['Domov', '/'], [$name, self::POSTS_PATH], [$sel['name'], null]] : [['Domov', '/'], [$name, null]];
        $heading = $sel ? "{$name}: {$sel['name']}" : $name;
        $this->output('site/listing', [
            'title' => $this->titleFor($heading . ($page > 1 ? " | stran {$page}" : '')),
            'ogTitle' => $heading,
            'description' => 'Novice in izobraževalni članki Inc.si o investiranju, kriptovalutah, plemenitih kovinah in osebnih financah.',
            'canonical' => $canonical,
            'noindex' => $this->s['discourage_indexing'] === '1',
            'ogType' => 'website',
            'ogImage' => null,
            'updated' => null,
            'category' => ['name' => $name, 'description' => 'Novice in izobraževalni članki na enem mestu, najnovejši najprej.'],
            'filters' => array_merge([['Vse', self::POSTS_PATH, !$sel]], array_map(fn($c) => [$c['name'], self::POSTS_PATH . '?vrsta=' . rawurlencode($c['url_prefix']), $sel && $sel['id'] === $c['id']], $cats)),
            'posts' => $posts,
            'page' => $page,
            'pages' => $pages,
            'base' => $base,
            'crumbs' => $crumbs,
            'jsonld' => $this->graph([
                $this->webPage($canonical, $heading, 'CollectionPage'),
                $this->breadcrumbList($crumbs, $canonical),
            ]),
        ]);
    }

    /** /avtorji: grid of authors with a published profile page (not a post listing). */
    private function renderAuthors(array $cat): void
    {
        if (isset($_GET['stran'])) {
            Response::redirect('/' . $cat['url_prefix'], 301);
        }
        $canonical = $this->url('/' . $cat['url_prefix']);
        $crumbs = [['Domov', '/'], [$cat['name'], null]];
        $authors = Authors::published();
        $this->output('site/authors', [
            'title' => $this->titleFor($cat['name']),
            'ogTitle' => $cat['name'],
            'description' => $cat['description'] ?: $this->s['default_meta_description'],
            'canonical' => $canonical,
            'noindex' => $this->s['discourage_indexing'] === '1' || (bool) $cat['noindex'],
            'ogType' => 'website',
            'ogImage' => null,
            'updated' => null,
            'category' => $cat,
            'authors' => $authors,
            'crumbs' => $crumbs,
            'jsonld' => $this->graph([
                $this->webPage($canonical, $cat['name'], 'CollectionPage'),
                $this->breadcrumbList($crumbs, $canonical),
            ]),
        ]);
    }

    /** Simple system page in the site layout (e.g. /odjava). $html is trusted markup built by the caller. */
    public function message(string $title, string $html, int $code = 200): void
    {
        $this->s = Settings::all();
        http_response_code($code);
        $this->output('site/message', [
            'title' => $this->titleFor($title),
            'ogTitle' => $title,
            'heading' => $title,
            'html' => $html,
            'description' => '',
            'canonical' => null,
            'noindex' => true,
            'ogType' => 'website',
            'ogImage' => null,
            'updated' => null,
            'crumbs' => [],
            'jsonld' => '',
        ]);
    }

    private function renderError(int $code, bool $placeholder = false): void
    {
        if (!$placeholder) {
            http_response_code($code);
        }
        $this->output('site/error', [
            'title' => $placeholder ? $this->s['site_name'] : $this->titleFor($code === 410 ? 'Stran ne obstaja več' : 'Strani ni mogoče najti'),
            'ogTitle' => $this->s['site_name'],
            'description' => '',
            'canonical' => $placeholder ? $this->url('/') : null,
            'noindex' => !$placeholder || $this->s['discourage_indexing'] === '1',
            'ogType' => 'website',
            'ogImage' => null,
            'updated' => null,
            'code' => $code,
            'placeholder' => $placeholder,
            'crumbs' => [],
            'jsonld' => '',
        ]);
    }

    private function output(string $view, array $data): void
    {
        header('Content-Type: text/html; charset=utf-8');
        if (!empty($data['noindex'])) {
            header('X-Robots-Tag: noindex');
        }
        $data += ['s' => $this->s, 'parts' => $this->templates(), 'currentPath' => Redirects::normalize(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/')];
        $data['newsletter'] = $view === 'site/error' ? '' : $this->newsletterBand($data['parts'], $data['currentPath']);
        echo \App\Cms\ResponsiveImages::filter(View::render($view, $data, 'site/layout'));
        \App\Cms\Stats::pageServed($data['currentPath']); // bots (people are counted by the page script)
    }

    // ------------------------------------------------------------------ helpers

    private function url(string $path): string
    {
        return rtrim($this->s['site_url'], '/') . $path;
    }

    private function titleFor(string $title): string
    {
        return strtr($this->s['title_template'], ['{title}' => $title, '{site}' => $this->s['site_name'], '{tagline}' => $this->s['site_tagline']]);
    }

    /** Give every <h2> an id (for anchors / table of contents). @return array{0: string, 1: list<array{id: string, text: string}>} */
    private function anchorHeadings(string $html): array
    {
        $list = [];
        $used = [];
        $html = preg_replace_callback('#<h2(\s[^>]*)?>(.*?)</h2>#is', static function ($m) use (&$list, &$used) {
            $attrs = $m[1] ?? '';
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));
            if (preg_match('/\sid="([^"]+)"/', $attrs, $id)) {
                $slug = $id[1];
            } else {
                $slug = Slug::make($text) ?: 'poglavje';
                for ($base = $slug, $i = 2; isset($used[$slug]); $i++) {
                    $slug = "{$base}-{$i}";
                }
                $attrs .= ' id="' . $slug . '"';
            }
            $used[$slug] = true;
            $list[] = ['id' => $slug, 'text' => $text];
            return "<h2{$attrs}>{$m[2]}</h2>";
        }, $html) ?? $html;
        return [$html, $list];
    }

    /** Templates that are site chrome, not blocks: {{block:…}} cannot insert them. */
    private const CHROME = ['header', 'menu', 'footer', 'cookie-notice'];
    /** Form ids already given out on this page: a second form of the same name gets obrazec-<name>-2. */
    private array $formIds = [];

    /** {{block:newsletter}} (on its own or wrapped in <p>) → the active template's HTML. Unknown/inactive keys vanish. */
    /**
     * {{posts:novice 3}} → the newest published articles as post cards (same markup as /novice).
     * Category = slug of a category with "Show publish date" (novice, izobrazevalno; never a testing section) or "all"; count 1-12 (default 3).
     */
    private function expandPosts(string $html): string
    {
        if (!str_contains($html, '{{posts:')) {
            return $html;
        }
        return preg_replace_callback('#(?:<p>\s*)?\{\{posts:([\w-]+)(?:\s+(\d+))?\}\}(?:\s*</p>)?#', function ($m) {
            $n = max(1, min(12, (int) ($m[2] ?? 3) ?: 3));
            $all = $m[1] === 'all';
            $q = Database::connection()->prepare(
                "SELECT c.title, c.path, c.excerpt, c.published_at, c.body, m.path AS image, m.alt AS image_alt
                 FROM content c JOIN categories cat ON cat.id = c.category_id LEFT JOIN media m ON m.id = c.featured_media_id
                 WHERE c.status = 'published' AND c.published_at <= UTC_TIMESTAMP() AND cat.show_date = 1 AND cat.is_testing = 0" . ($all ? '' : ' AND cat.slug = ?') . "
                 ORDER BY c.published_at DESC LIMIT {$n}"
            );
            $q->execute($all ? [] : [$m[1]]);
            $posts = $q->fetchAll();
            if (!$posts) {
                return '';
            }
            ob_start();
            foreach ($posts as $p) {
                include BASE_PATH . '/templates/site/partials/post-card.php';
            }
            return '<div class="post-grid">' . ob_get_clean() . '</div>';
        }, $html) ?? $html;
    }

    private function expandBlocks(string $html): string
    {
        if (!str_contains($html, '{{block:')) {
            return $html;
        }
        $parts = $this->templates();
        return preg_replace_callback('#(?:<p>\s*)?\{\{block:([\w-]+)\}\}(?:\s*</p>)?#', function ($m) use ($parts) {
            if (in_array($m[1], self::CHROME, true) || !isset($parts[$m[1]])) {
                return '';
            }
            return '<div class="block--' . $m[1] . '">' . $parts[$m[1]]['body'] . '</div>';
        }, $html) ?? $html;
    }

    /** Sidebar beside articles (Templates → Article sidebar): posvet invitation + {{block:newsletter}}. Empty when switched off. */
    private function articleAside(string $path): string
    {
        $t = $this->templates()['article-aside'] ?? null;
        $html = $t ? trim($this->expandBlocks((string) $t['body'])) : '';
        return $html === '' ? '' : $this->prepareForms($html, $path);
    }

    /** Newsletter form as the footer's top row (Forms → Forms → E-novice: "Show in the footer", "Hide on"). Not on error pages. */
    private function newsletterBand(array $parts, string $path): string
    {
        $t = $parts['newsletter'] ?? null;
        if (!$t || ($t['data']['show_footer'] ?? '1') !== '1') {
            return '';
        }
        foreach (preg_split('/\R/', (string) ($t['data']['hide_paths'] ?? '')) ?: [] as $hide) {
            $hide = rtrim(trim($hide), '/');
            if ($hide !== '' && (rtrim($path, '/') === $hide || (str_ends_with($hide, '/*') && str_starts_with($path, substr($hide, 0, -1))))) {
                return '';
            }
        }
        return $this->prepareForms($t['body'], $path);
    }

    /** <form action="/obrazec" data-form="posvet"> → id="obrazec-posvet" + hidden anti-spam fields. */
    private function prepareForms(string $html, string $page): string
    {
        return preg_replace_callback('#<form\b([^>]*\baction="/obrazec"[^>]*)>#i', function ($m) use ($page) {
            $attrs = $m[1];
            $name = preg_match('/data-form="([\w-]+)"/', $attrs, $f) ? $f[1] : 'kontakt';
            if (preg_match('/\sid="([\w-]+)"/', $attrs, $idm)) {
                $id = $idm[1];
            } else {
                $id = 'obrazec-' . $name;
                for ($i = 2; isset($this->formIds[$id]); $i++) {
                    $id = "obrazec-{$name}-{$i}";
                }
                $attrs .= ' id="' . $id . '"';
            }
            $this->formIds[$id] = true;
            if (!preg_match('/\smethod="/i', $attrs)) {
                $attrs .= ' method="post"';
            }
            return '<form' . $attrs . '>' . FormController::hiddenFields($name, $page, $id, str_contains($attrs, 'data-success='));
        }, $html) ?? $html;
    }

    /** Active templates keyed by tkey, with placeholders replaced. */
    private function templates(): array
    {
        static $out = null;
        if ($out !== null) {
            return $out;
        }
        $out = [];
        foreach (Database::connection()->query('SELECT tkey, body, data FROM templates WHERE is_active = 1')->fetchAll() as $t) {
            $t['body'] = Icons::expand(MediaLibrary::applyAltText(strtr((string) $t['body'], ['{year}' => date('Y'), '{site_name}' => View::e($this->s['site_name'])])));
            $t['data'] = json_decode((string) $t['data'], true) ?: [];
            $out[$t['tkey']] = $t;
        }
        if ($n = \App\Cms\Forms::newsletter()) { // newsletter form: Admin → Forms → Forms (footer band and {{block:newsletter}})
            $n['body'] = Icons::expand(MediaLibrary::applyAltText(strtr($n['body'], ['{year}' => date('Y'), '{site_name}' => View::e($this->s['site_name'])])));
            $out['newsletter'] = $n + ['tkey' => 'newsletter'];
        }
        return $out;
    }

    // ------------------------------------------------------------------ structured data (JSON-LD)

    private function jsonLd(array $item, string $canonical, array $crumbs, ?array $image, string $body, bool $isHome, ?array $profile = null): string
    {
        $page = $this->webPage($canonical, $item['title'], $profile ? 'ProfilePage' : 'WebPage', $item, $image);
        $nodes = [];
        if ($profile && !$profile['is_organization']) {
            $page['mainEntity'] = ['@id' => $canonical . '#person'];
            $nodes[] = array_filter([
                '@type' => 'Person',
                '@id' => $canonical . '#person',
                'name' => $profile['name'],
                'url' => $canonical,
                'jobTitle' => $profile['job_title'] ?: null,
                'description' => $profile['bio'] ?: null,
                'image' => $profile['image'] ? $this->url($profile['image']) : null,
                'worksFor' => ['@id' => $this->url('/') . '#organization'],
            ] + \App\Cms\AuthorContact::schema($profile));
        } elseif ($profile) {
            $page['mainEntity'] = ['@id' => $this->url('/') . '#organization'];
        }
        array_unshift($nodes, $page);
        if (!$isHome) {
            $nodes[] = $this->breadcrumbList($crumbs, $canonical);
        }
        if ($item['show_date']) {
            $nodes[] = array_filter([
                // Novice are news (Google: NewsArticle); educational articles stay Article.
                '@type' => ($item['category_slug'] ?? '') === 'novice' ? 'NewsArticle' : 'Article',
                '@id' => $canonical . '#article',
                'articleSection' => $item['category_name'] ?? null,
                'headline' => mb_substr($item['title'], 0, 110),
                'description' => $item['meta_description'] ?: $item['excerpt'],
                'datePublished' => $item['published_at'] ? date('c', strtotime($item['published_at'] . ' UTC')) : null,
                'dateModified' => date('c', strtotime($item['updated_at'] . ' UTC')),
                // No named author, or the company account: the organization is the author, not a "Person" called Incrementum.
                'author' => $item['author_name'] && !$item['author_is_org']
                    ? array_filter(['@type' => 'Person', 'name' => $item['author_name'], 'url' => $item['author_url'] ? $this->url($item['author_url']) : null,
                                    '@id' => $item['author_url'] ? $this->url($item['author_url']) . '#person' : null])
                    : ['@id' => $this->url('/') . '#organization'],
                'publisher' => ['@id' => $this->url('/') . '#organization'],
                'image' => $image ? array_filter(['@type' => 'ImageObject', 'url' => $this->url($image['path']),
                                                  'width' => (int) $image['width'] ?: null, 'height' => (int) $image['height'] ?: null]) : null,
                'mainEntityOfPage' => ['@id' => $canonical . '#webpage'],
                'inLanguage' => $this->s['site_language'],
            ]);
        }
        // FAQPage from <details class="faq-item"> blocks.
        if (preg_match_all('#<details[^>]*class="[^"]*faq-item[^"]*"[^>]*>\s*<summary[^>]*>(.*?)</summary>(.*?)</details>#is', $body, $faq, PREG_SET_ORDER)) {
            $nodes[] = [
                '@type' => 'FAQPage',
                '@id' => $canonical . '#faq',
                'mainEntity' => array_map(fn($q) => [
                    '@type' => 'Question',
                    'name' => trim(html_entity_decode(strip_tags($q[1]), ENT_QUOTES, 'UTF-8')),
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(preg_replace('/\s+/', ' ', strip_tags($q[2], '<p><a><strong><em><ul><ol><li><br>')))],
                ], $faq),
            ];
        }
        return $this->graph($nodes);
    }

    private function webPage(string $url, string $name, string $type = 'WebPage', ?array $item = null, ?array $image = null): array
    {
        return array_filter([
            '@type' => $type,
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => $name,
            'isPartOf' => ['@id' => $this->url('/') . '#website'],
            'about' => ['@id' => $this->url('/') . '#organization'],
            'datePublished' => !empty($item['published_at']) ? date('c', strtotime($item['published_at'] . ' UTC')) : null,
            'dateModified' => !empty($item['updated_at']) ? date('c', strtotime($item['updated_at'] . ' UTC')) : null,
            'primaryImageOfPage' => $image ? ['@type' => 'ImageObject', 'url' => $this->url($image['path']), 'width' => (int) $image['width'], 'height' => (int) $image['height']] : null,
            'inLanguage' => $this->s['site_language'],
        ]);
    }

    private function breadcrumbList(array $crumbs, string $current): array
    {
        $items = [];
        foreach ($crumbs as $i => [$name, $href]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $href ? $this->url($href) : $current];
        }
        return ['@type' => 'BreadcrumbList', '@id' => $current . '#breadcrumb', 'itemListElement' => $items];
    }

    /** Organization + WebSite are on every page; page-specific nodes are appended. */
    private function graph(array $nodes): string
    {
        $s = $this->s;
        $home = $this->url('/');
        $logo = $s['org_logo_media_id'] ? MediaLibrary::find((int) $s['org_logo_media_id']) : null;
        $org = array_filter([
            '@type' => ['FinancialService', 'Organization'],
            '@id' => $home . '#organization',
            'name' => $s['org_name'] ?: $s['site_name'],
            'url' => $home,
            'logo' => ['@type' => 'ImageObject', 'url' => $this->url($logo['path'] ?? '/assets/brand/logo-inc-si.png')],
            'email' => $s['org_email'] ?: null,
            'telephone' => $s['org_phone'] ?: null,
            'foundingDate' => $s['org_founded'] ?: null,
            'address' => $s['org_street'] ? ['@type' => 'PostalAddress', 'streetAddress' => $s['org_street'], 'postalCode' => $s['org_postcode'],
                                             'addressLocality' => $s['org_city'], 'addressCountry' => $s['org_country']] : null,
            'hasCredential' => $s['org_license'] ? ['@type' => 'EducationalOccupationalCredential', 'credentialCategory' => 'license', 'name' => $s['org_license']] : null,
            'sameAs' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $s['social_profiles'])))) ?: null,
        ]);
        $site = ['@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => $s['site_name'],
                 'publisher' => ['@id' => $home . '#organization'], 'inLanguage' => $s['site_language'],
                 'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $this->url(self::SEARCH_PATH) . '?q={search_term_string}'],
                                       'query-input' => 'required name=search_term_string']];
        return json_encode(['@context' => 'https://schema.org', '@graph' => [$org, $site, ...$nodes]],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    }
}
