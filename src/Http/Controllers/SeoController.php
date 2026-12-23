<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Settings;

/**
 * /robots.txt and /sitemap.xml, driven by Settings → SEO:
 *  - "Hide the whole site from search engines" → robots.txt disallows everything and names no sitemap.
 *  - "Generate XML sitemap" off → /sitemap.xml is 404 and robots.txt names no sitemap.
 *  - "Extra robots.txt rules" are appended to the User-agent: * group.
 * The sitemap lists published content that is indexable: category "Include in XML sitemap" on, not noindex
 * (own robots or category), no canonical pointing elsewhere; plus category listing pages (/novice, ...). Testing sections never.
 * The admin path is deliberately not listed in robots.txt (it would reveal it); admin sends noindex itself.
 * Also /.well-known/security.txt (RFC 9116, contact from Settings → SEO) and /llms.txt (site summary for AI assistants,
 * built from the same indexable content as the sitemap).
 */
final class SeoController
{
    private array $s;

    public function __construct()
    {
        $this->s = Settings::all();
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        if ($this->s['discourage_indexing'] === '1') {
            echo "# Site hidden from search engines (Settings → SEO).\nUser-agent: *\nDisallow: /\n";
            return;
        }
        // Form endpoint, API for AI assistants, unsubscribe links. (/uploads/originals/ is deliberately not named: listing it would reveal it.)
        $lines = ['User-agent: *', 'Disallow: /obrazec', 'Disallow: /api/', 'Disallow: /odjava'];
        foreach (preg_split('/\R/', (string) $this->s['robots_txt_extra']) ?: [] as $l) {
            if (($l = trim($l)) !== '') {
                $lines[] = $l;
            }
        }
        if (!preg_grep('/^(Allow|Disallow):\s*\/?\s*$/i', $lines)) {
            $lines[] = 'Allow: /';
        }
        if ($this->s['sitemap_enabled'] === '1') {
            $lines[] = '';
            $lines[] = 'Sitemap: ' . $this->url('/sitemap.xml');
        }
        echo implode("\n", $lines) . "\n";
    }

    public function sitemap(): void
    {
        if ($this->s['sitemap_enabled'] !== '1') {
            (new SiteController())->handle('GET', '/sitemap.xml'); // regular 404 page
            return;
        }
        $db = Database::connection();
        $home = (int) $this->s['homepage_content_id'];
        $urls = [];
        $rows = $db->query(
            "SELECT c.id, c.path, c.canonical_url, c.updated_at FROM content c JOIN categories cat ON cat.id = c.category_id
             WHERE c.status = 'published' AND (c.published_at IS NULL OR c.published_at <= UTC_TIMESTAMP()) AND cat.in_sitemap = 1 AND cat.is_testing = 0
               AND (c.robots = 'index' OR (c.robots = 'inherit' AND cat.noindex = 0))
             ORDER BY c.path"
        )->fetchAll();
        foreach ($rows as $r) {
            $loc = (int) $r['id'] === $home ? '/' : $r['path'];
            if ($r['canonical_url'] !== '' && rtrim($r['canonical_url'], '/') !== rtrim($this->url($loc), '/') && $r['canonical_url'] !== $loc) {
                continue; // canonical elsewhere: the other URL is the one to index
            }
            $urls[$loc] = $r['updated_at'];
        }
        $cats = $db->query(
            "SELECT cat.url_prefix, MAX(c.updated_at) AS updated FROM categories cat
             JOIN content c ON c.category_id = cat.id AND c.status = 'published' AND (c.published_at IS NULL OR c.published_at <= UTC_TIMESTAMP())
             WHERE cat.url_prefix <> '' AND cat.in_sitemap = 1 AND cat.noindex = 0 AND cat.is_testing = 0 GROUP BY cat.id"
        )->fetchAll();
        foreach ($cats as $c) {
            $urls['/' . trim($c['url_prefix'], '/')] ??= $c['updated'];
        }
        $latest = $db->query("SELECT MAX(c.updated_at) FROM content c JOIN categories cat ON cat.id = c.category_id WHERE c.status = 'published' AND (c.published_at IS NULL OR c.published_at <= UTC_TIMESTAMP()) AND cat.show_date = 1 AND cat.noindex = 0 AND cat.is_testing = 0")->fetchColumn();
        if ($latest) {
            $urls[SiteController::POSTS_PATH] ??= $latest; // all articles together
        }
        ksort($urls);
        if (isset($urls['/'])) {
            $urls = ['/' => $urls['/']] + $urls;
        }

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        $e = static fn(string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $loc => $mod) {
            $lastmod = $mod ? (new \DateTimeImmutable((string) $mod, new \DateTimeZone('UTC')))->format('Y-m-d') : null;
            echo '  <url><loc>' . $e($this->url($loc)) . '</loc>' . ($lastmod ? "<lastmod>{$lastmod}</lastmod>" : '') . "</url>\n";
        }
        echo "</urlset>\n";
    }

    /** RFC 9116. Expires is always about a year ahead, so the file never goes stale. */
    public function securityTxt(): void
    {
        $email = trim((string) ($this->s['security_email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            (new SiteController())->handle('GET', '/.well-known/security.txt');
            return;
        }
        $expires = gmdate('Y-m-d', strtotime('+364 days')) . 'T00:00:00.000Z';
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        echo "Contact: mailto:{$email}\nExpires: {$expires}\nPreferred-Languages: sl, en\n"
            . 'Canonical: ' . $this->url('/.well-known/security.txt') . "\n";
    }

    /**
     * /llms.txt (llmstxt.org): what the site is and its main pages, as Markdown links with their descriptions.
     * Same rules as the sitemap (published, indexable, in the sitemap). Articles: the newest per category.
     * Hidden from search engines (Settings → SEO) = 404, like the sitemap.
     */
    public function llmsTxt(): void
    {
        if ($this->s['discourage_indexing'] === '1') {
            (new SiteController())->handle('GET', '/llms.txt');
            return;
        }
        $db = Database::connection();
        $home = (int) $this->s['homepage_content_id'];
        $rows = $db->query(
            "SELECT c.id, c.title, c.path, c.meta_description, c.excerpt, c.published_at, cat.name AS category, cat.show_date, cat.sort_order
             FROM content c JOIN categories cat ON cat.id = c.category_id
             WHERE c.status = 'published' AND c.published_at <= UTC_TIMESTAMP() AND cat.in_sitemap = 1 AND cat.is_testing = 0
               AND (c.robots = 'index' OR (c.robots = 'inherit' AND cat.noindex = 0))
               AND (c.canonical_url = '' OR c.canonical_url IS NULL)
             ORDER BY cat.sort_order, IF(cat.show_date = 1, c.published_at, NULL) DESC, c.title"
        )->fetchAll();
        $one = static fn(?string $t): string => trim(mb_substr(preg_replace('/\s+/u', ' ', strip_tags((string) $t)) ?? '', 0, 220));
        $groups = [];
        $homeDesc = '';
        foreach ($rows as $r) {
            if ((int) $r['id'] === $home) {
                $homeDesc = $one($r['meta_description'] ?: $r['excerpt']);
                continue; // the summary above stands for the homepage
            }
            if ($r['show_date'] && count($groups[$r['category']] ?? []) >= 25) {
                continue;
            }
            $desc = $one($r['meta_description'] ?: $r['excerpt']);
            $groups[$r['category']][] = '- [' . str_replace(['[', ']'], ['(', ')'], $r['title']) . '](' . $this->url($r['path']) . ')' . ($desc !== '' ? ": {$desc}" : '');
        }
        $name = (string) $this->s['site_name'];
        $summary = $one($this->s['default_meta_description'] ?: $this->s['site_tagline']) ?: $homeDesc;
        $about = array_filter([
            $this->s['org_name'] ? "Spletno mesto upravlja {$this->s['org_name']}" . ($this->s['org_city'] ? ", {$this->s['org_city']}" : '') . '.' : '',
            $this->s['org_license'] ? 'Dovoljenje: ' . rtrim($one($this->s['org_license']), '.') . '.' : '',
            'Vsebine so v slovenščini in so splošne informacije, ne naložbeni nasvet. Vsi članki: ' . $this->url(SiteController::POSTS_PATH) . '.',
        ]);
        $out = "# {$name}\n\n" . ($summary !== '' ? "> {$summary}\n\n" : '') . implode(' ', $about) . "\n";
        foreach ($groups as $cat => $lines) {
            $out .= "\n## {$cat}\n\n" . implode("\n", $lines) . "\n";
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo $out;
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->s['site_url'], '/') . $path;
    }
}
