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
 * (own robots or category), no canonical pointing elsewhere; plus category listing pages (/novice, ...).
 * The admin path is deliberately not listed in robots.txt (it would reveal it); admin sends noindex itself.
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
             WHERE c.status = 'published' AND cat.in_sitemap = 1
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
             JOIN content c ON c.category_id = cat.id AND c.status = 'published'
             WHERE cat.url_prefix <> '' AND cat.in_sitemap = 1 AND cat.noindex = 0 GROUP BY cat.id"
        )->fetchAll();
        foreach ($cats as $c) {
            $urls['/' . trim($c['url_prefix'], '/')] ??= $c['updated'];
        }
        $latest = $db->query("SELECT MAX(c.updated_at) FROM content c JOIN categories cat ON cat.id = c.category_id WHERE c.status = 'published' AND cat.show_date = 1 AND cat.noindex = 0")->fetchColumn();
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

    private function url(string $path): string
    {
        return rtrim((string) $this->s['site_url'], '/') . $path;
    }
}
