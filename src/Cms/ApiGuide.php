<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Settings;

/**
 * What an AI assistant reads before it works through the API (GET /api/v1/instructions) and the reusable
 * elements it may use (GET /api/v1/elements). Both are built from design/design-system.html, so the API
 * always tells the same rules as the design system; Admin → API → Instructions adds the site's own rules.
 */
final class ApiGuide
{
    public const VERSION = '2.0';
    /** Design-system sections included (as text) in the instructions, in this order. */
    /** Components whose HTML is printed in the instructions (the ones articles use most), so an assistant needs no extra call. */
    private const ARTICLE_COMPONENTS = ['c-warning', 'c-notice', 'c-faq', 'c-steps', 'c-datatable', 'c-stats', 'c-image', 'c-more'];
    private const SECTIONS = ['ai-rules', 'voice', 'locale', 'color', 'type', 'imagery', 'icons', 'page-types', 'best-practices', 'articles', 'charts'];
    /** API categories: articles and pages. Author profiles are kept in sync with user accounts, so they stay out. */
    public const CATEGORY_SLUGS = ['pages', 'noindex', 'izobrazevalno', 'novice', 'testing'];
    /** Media categories whose images an assistant may reuse (listed in the instructions with how often they are used). */
    public const LIBRARY_CATEGORIES = ['stock', 'ikone'];

    public const DEFAULT_RULES = <<<'TXT'
- Write in Slovenian for Slovenian readers. Never use the em dash (U+2014); use a hyphen "-" or a vertical bar "|".
- inc.si is the educational and news site of Incrementum d.o.o. It must NOT contain strategy content: no names of investment strategies or products (INC+, CORE), no strategy returns or performance figures, no links to strategy pages. That content lives only on incrementum.si.
- Never promise returns. Every market figure needs its period and source. Add the investment warning component where figures or offers appear.
- The only forms allowed on the site are: consultation sign-up (/posvet), the newsletter and the e-book sign-ups. Do not create new forms; link to /posvet instead.
- Use the components and classes from GET /api/v1/elements. No inline styles, <style> or <script> in the body. Page CSS (field "css") is allowed for what the components can not do; page JavaScript (field "js") waits for an administrator's approval (in category "testing" the person's yes in the chat is enough: confirm_code).
- Images: upload them through POST /api/v1/media (they are converted to WebP automatically), write a meaningful Slovenian alt text, then use the returned "html" snippet. Never hotlink images from other sites.
- New content is created as a draft. A person reviews it in the admin before it goes live, unless your key may publish.
- Tests go to category "testing" (/test/): published at once, but opened only with the testing password. Never link to /test/ from public content.
- Do not change pages you were not asked to change. Before editing, read the current version (GET /api/v1/content/{id}) and keep everything you do not need to change.
TXT;

    public static function rules(): string
    {
        $r = trim((string) Settings::get('api_rules'));
        return $r !== '' ? $r : self::DEFAULT_RULES;
    }

    /** Full instructions as Markdown for one key. */
    public static function instructions(array $key, string $baseUrl): string
    {
        $state = ApiKeys::state($key);
        $expires = $key['expires_at'] ? $key['expires_at'] . ' UTC' : 'never (permanent until revoked)';
        $publish = $key['can_publish']
            ? 'You MAY publish (status "published") and edit published content. Still prefer drafts for new content unless you were asked to publish.'
            : 'You may NOT publish. Create and edit drafts only; published content is read-only for you. A person publishes it in the admin.';
        $md = "# inc.si content API | instructions for AI assistants (v" . self::VERSION . ")\n\n"
            . "You are connected to the content management system of **inc.si** (Incrementum d.o.o., Slovenia). Read this whole document before you do anything else. "
            . "Until you have fetched it once, every other endpoint refuses requests (HTTP 428).\n\n"
            . "## 1. Your access\n\n"
            . "- Key: **{$key['name']}** (`{$key['public_id']}`), status: {$state}, expires: {$expires}.\n"
            . "- {$publish}\n"
            . "- Your permissions (set by an administrator; requests outside them are refused with HTTP 403):\n"
            . implode('', array_map(fn($l) => "  - {$l}\n", ApiKeys::describe($key)))
            . (in_array('testing', ApiKeys::categories($key), true) ? "- **Testing section** (`category` `testing`, URL `/test/<slug>`): the exception to the publishing rules above. What you create there is published at once, whatever your publish permission (status \"draft\" is ignored when creating), later changes apply right away without approval, and it doesn't count towards the daily limit. The pages open only with the testing password, are never indexed and never appear in lists, search or the sitemap. You can't see the password: tell the person that the page needs it (they find it in the admin, Settings → General). **Page CSS and JavaScript** need only the person's confirmation there, not an administrator's approval: write the code, tell the person in plain words what it does, and after they say yes send it with `\"confirm_code\": true`. Never send `confirm_code` without that yes; ask again when the code changes. Without it the request returns HTTP 422 `confirm_code` and nothing is saved. Changing `category` to a public section makes the item a draft there; it goes public only when it is published, and its JavaScript then waits for an administrator's approval.\n" : '')
            . ($key['review_live'] ? "- Changes to a **published** item are not applied right away: they are saved as a proposal (`awaiting_approval.changes`) and go live when an administrator approves them. Further PATCHes add to the same proposal.\n" : '')
            . ($key['author_id'] ? "- The author is fixed for your key: you don't need to send `author_id`; a different one is ignored.\n" : '')
            . "- URL (`slug`, `parent_id`, `category`): change it freely on a draft (fix the draft, never create a second copy). "
            . ($key['can_publish'] ? "On published content you may change it too; the site adds a 301 redirect from the old URL automatically. Do it only when there is a real reason, because the URL may already be shared and indexed.\n"
                                   : "On published content it is locked for your key (ignored with a warning); ask a person.\n")
            . "- You can never delete anything. To take a page offline, a key with publish permission sets its status to \"draft\".\n"
            . "- Every change is logged, and the previous version of edited content is kept so a person can restore it.\n"
            . "- Limit: 120 requests per minute.\n\n"
            . "## 2. How to work\n\n"
            . "Work only through this API: send the requests yourself (your code environment, web requests or GPT Actions, whichever this chat has). Do not operate the admin or the site in a browser and do not ask the person to run requests for you. "
            . "If inc.si can't be reached from your environment, stop and tell the person, instead of looking for another way in (in claude.ai, inc.si must be on the allowed domains in Settings → Capabilities). "
            . ($key['expires_at'] ? "Your key works for a limited time (see section 1). If a request returns HTTP 401 because the key has expired, stop and ask the person to extend it in the admin; then continue with the same key.\n\n"
                                  : "Your key works until an administrator revokes it. If a request returns HTTP 401, stop and tell the person; don't retry with another key.\n\n")
            . "1. Read these instructions (done).\n"
            . "2. Get the building blocks: `GET /api/v1/elements` (list) and `GET /api/v1/elements?id=c-faq` (one component with its HTML). Copy component markup exactly; only change the texts, links and images.\n"
            . "3. Look at existing content first: `GET /api/v1/content?category=novice&q=…`. Avoid duplicates; link related articles with relative links.\n"
            . "4. Images: for the featured image and illustrations first choose a fitting image from the media library (section 5: Stock and Ikone, with how often each is used) and vary them; upload a new one only when none fits or you have a specific image (screenshot, photo you were given). **Charts are never images**: never upload a chart picture, not even one you drew yourself in code. Write the chart as `<figure class=\"chart\">` with the figures in an HTML table (section Charts in the design system below); it is drawn on the page in brand colours, stays sharp, can be read by search engines and costs a few hundred characters instead of a large base64 upload. Upload: `POST /api/v1/media` (JSON `{\"url\": \"https://…\", \"alt\"}` to import a file from a public link, `{\"filename\",\"data_base64\",\"alt\"}`, multipart field `file`, or in ChatGPT a file from the chat via `openaiFileIdRefs`). Prefer `url` (the site downloads the file itself); send `data_base64` only for a small file (shrink it first: at most 1600 px wide, about 300 KB). Never upload a chart (see below). Use the returned `id` as `featured_media_id` and its `html` inside the body.\n"
            . ($key['author_id'] ? "5. The author is fixed for your key (`GET /api/v1/authors` shows it).\n" : "5. Choose the author: `GET /api/v1/authors`. Every publication needs `author_id`; ask the person who the author is if it is not clear.\n")
            . "6. Create: `POST /api/v1/content` with JSON. Edit: `PATCH /api/v1/content/{id}` (or POST to the same URL) with only the fields you change.\n"
            . "7. Check the response: `warnings` lists problems (unknown classes, missing alt, em dashes replaced, …). Fix them with another PATCH.\n"
            . "8. Report back to the person: title, status and `edit_url` (where they review and publish it).\n\n"
            . "Forms: e-mails after a form (e-books, follow-ups) are sent by the central lead system, not through this API. "
            . ($key['can_automations'] ? "`GET /api/v1/forms` lists the forms and their `form_key` (the `data-form` in the page HTML).\n\n" : "Your key has no access to the list of forms.\n\n")
            . "HTML and CSS only: a key that may publish publishes directly. JavaScript (`js`) outside the testing section: it never runs until an administrator approves it in the admin; if you ask to publish an item that has new JavaScript, "
            . "it stays a draft and is published when they approve (`awaiting_approval` in the response). Changed JavaScript on a published page waits the same way while the page keeps its previous JavaScript. "
            . "Executable code in the body (<script>, onclick=…, javascript: links, foreign iframes and forms, meta refresh) is removed, CSS that loads other sites or runs code is removed, and input that looks like "
            . "an injection payload (SQL escapes, PHP or server-side code) is refused with HTTP 422.\n\n"
            . "Content fields: `category` (slug), `title`, `author_id` (required when creating, from /authors), `slug` (optional, made from the title), `parent_id` (pages only), `excerpt` (1–2 sentences for lists and sharing), "
            . "`body` (HTML, see the design rules), `css` (page CSS, optional), `js` (page JavaScript, waits for approval; in `testing` see `confirm_code`), `confirm_code` (true = the person agreed to this CSS/JS; only for `testing`), `meta_title` (≤ 60 chars), `meta_description` (70–160 chars), `focus_keyword`, `featured_media_id`, `status` (draft|published), `published_at` (ISO 8601 with time zone, optional). **Scheduled publishing**: `status` \"published\" with a future `published_at` (e.g. `2026-12-24T08:00:00+01:00`) keeps the item off the site, lists, search and sitemap until that moment, then it goes live by itself; the response shows `scheduled: true`. Needs a key that may publish; without it, save a draft and tell the person the wanted date.\n\n"
            . "## 3. Site rules\n\n" . self::rules() . "\n\n"
            . "## 4. Categories and URLs\n\n" . self::categoriesText() . "\n\n"
            . "## 5. Images from the media library\n\n" . self::libraryImagesText() . "\n\n"
            . "## 6. Design system (graphic identity and writing rules)\n\n"
            . "Source: the inc.si design system. The CMS renders the page title (H1), header, footer, breadcrumbs, feedback and share buttons, author box and newsletter band; your `body` is only the content.\n\n"
            . self::designText() . "\n\n"
            . "## 7. Elements you can use\n\n" . self::elementsText() . "\n\n"
            . "## 8. API reference\n\n"
            . "Base URL: `{$baseUrl}/api/v1`. Auth header: `Authorization: Bearer <public id>.<secret>`. JSON in and out (UTF-8). OpenAPI description: `{$baseUrl}/api/v1/openapi.json`.\n\n"
            . "| Method | Path | What it does |\n|---|---|---|\n"
            . "| GET | /instructions | This document |\n"
            . "| GET | /categories | Categories with URL prefixes |\n"
            . "| GET | /authors | Authors to choose from (author_id) |\n"
            . "| GET | /elements | Components, blocks and placeholders (`?id=` for one with HTML) |\n"
            . "| GET | /icons?q= | Search the icon set (use as `{icon:name 24}` in the body) |\n"
            . "| GET | /content | List (`category`, `status`, `q`, `page`) |\n"
            . "| GET | /content/{id} | One item with its full body |\n"
            . "| POST | /content | Create (draft by default; in `testing` published at once) |\n"
            . "| PATCH or POST | /content/{id} | Update the fields you send |\n"
            . "| GET | /media | Media library (`q`, `kind`, `category`, `page`) |\n"
            . "| GET | /media/{id} | One file |\n"
            . "| POST | /media | Upload an image or PDF |\n"
            . "| PATCH or POST | /media/{id} | Change alt text or title |\n"
            . "| GET | /forms | Forms on the site (form keys) |\n";
        return str_replace("\u{2014}", '-', $md);
    }

    private static function categoriesText(): string
    {
        $out = [];
        foreach (self::categories() as $c) {
            $prefix = $c['url_prefix'] !== '' ? "/{$c['url_prefix']}/<slug>" : '/<slug> (or /<parent path>/<slug>)';
            $use = match ($c['slug']) {
                'pages' => 'site pages (landing pages, about, legal); may have a parent page',
                'noindex' => 'pages hidden from search engines (thank-you pages, campaign pages)',
                'izobrazevalno' => 'educational articles (evergreen explainers, guides)',
                'novice' => 'news and commentary (dated)',
                'testing' => 'tests, only when the person asks for one: published at once, opened only with the testing password, never indexed or listed; do not link to it from public content',
                default => '',
            };
            $out[] = "- `{$c['slug']}` | {$c['name']} | URL {$prefix} | {$use}";
        }
        return implode("\n", $out);
    }

    /**
     * Images from Stock and Ikone with how often they are used, so an assistant picks a fitting one and does not put
     * the same picture on every article (it used to take the first search hit every time).
     */
    public static function libraryImagesText(): string
    {
        $rows = self::libraryImages();
        if (!$rows) {
            return 'The library has no images in Stock or Ikone yet: upload your own (`POST /api/v1/media`).';
        }
        $recent = array_values(array_unique(Database::connection()->query("SELECT c.featured_media_id FROM content c JOIN categories cat ON cat.id = c.category_id
                                                  WHERE cat.show_date = 1 AND cat.is_testing = 0 AND c.featured_media_id IS NOT NULL ORDER BY c.created_at DESC LIMIT 10")->fetchAll(\PDO::FETCH_COLUMN)));
        $md = "Licensed images you may reuse (media categories Stock = photos for article headers, post cards and backgrounds; Ikone = small graphics and icons, not for featured images). "
            . "Rules: read the alt text and choose the image whose motif fits the topic; **do not use the same image every time**: prefer images with low use, never take a featured image of one of the 10 newest articles"
            . ($recent ? ' (ids ' . implode(', ', array_map('intval', $recent)) . ')' : '')
            . ", and do not use one image twice on a page. Use the `id` as `featured_media_id`; in the body use `<img>` from `GET /api/v1/media/{id}` (`html`). "
            . "Filter the library with `GET /api/v1/media?category=stock` or `?category=ikone`. If nothing fits, upload a new image instead of forcing one.\n\n"
            . "| id | Category | Motif (alt text / title) | Size | Featured on | In bodies |\n|---|---|---|---|---|---|\n";
        foreach ($rows as $r) {
            $motif = trim((string) ($r['alt'] ?: $r['title'] ?: pathinfo((string) $r['original_name'], PATHINFO_FILENAME)));
            $md .= '| ' . (int) $r['id'] . ' | ' . $r['category'] . ' | ' . str_replace(['|', "\n"], ['/', ' '], $motif) . ' | '
                . ($r['width'] ? (int) $r['width'] . '×' . (int) $r['height'] : '-') . ' | ' . (int) $r['featured'] . ' | ' . (int) $r['in_body'] . " |\n";
        }
        return rtrim($md);
    }

    /** @return list<array> images in LIBRARY_CATEGORIES with use counts (featured, in bodies), least used first */
    public static function libraryImages(): array
    {
        $db = Database::connection();
        $in = implode(',', array_fill(0, count(self::LIBRARY_CATEGORIES), '?'));
        $q = $db->prepare("SELECT m.id, m.path, m.alt, m.title, m.original_name, m.width, m.height, mc.name AS category,
                                  (SELECT COUNT(*) FROM content c WHERE c.featured_media_id = m.id) AS featured
                           FROM media m JOIN media_categories mc ON mc.id = m.category_id
                           WHERE mc.slug IN ({$in}) AND m.kind = 'image' ORDER BY mc.sort_order, m.id");
        $q->execute(self::LIBRARY_CATEGORIES);
        $rows = $q->fetchAll();
        if (!$rows) {
            return [];
        }
        // Use in bodies: data-media-id="ID" or the file path (also its -800w style variants).
        $byId = $byPath = [];
        foreach ($rows as $i => $r) {
            $rows[$i]['in_body'] = 0;
            $byId[(int) $r['id']] = $i;
            $byPath[preg_replace('/\.[a-z0-9]+$/i', '', (string) $r['path'])] = $i;
        }
        foreach ($db->query('SELECT body FROM content')->fetchAll(\PDO::FETCH_COLUMN) as $body) {
            $seen = [];
            if (preg_match_all('/data-media-id="(\d+)"/', (string) $body, $m)) {
                foreach ($m[1] as $id) {
                    if (isset($byId[(int) $id])) $seen[$byId[(int) $id]] = true;
                }
            }
            if (preg_match_all('#(/uploads/[^"\'\s)]+?)(?:-\d+w)?\.[a-z0-9]+#i', (string) $body, $m)) {
                foreach ($m[1] as $p) {
                    if (isset($byPath[$p])) $seen[$byPath[$p]] = true;
                }
            }
            foreach (array_keys($seen) as $i) {
                $rows[$i]['in_body']++;
            }
        }
        usort($rows, fn($a, $b) => [$a['category'] === 'Ikone', (int) $a['featured'] + (int) $a['in_body'], (int) $a['id']]
                                   <=> [$b['category'] === 'Ikone', (int) $b['featured'] + (int) $b['in_body'], (int) $b['id']]);
        return $rows;
    }

    /** @return list<array> categories the API may use */
    public static function categories(): array
    {
        $in = implode(',', array_fill(0, count(self::CATEGORY_SLUGS), '?'));
        $q = Database::connection()->prepare("SELECT id, name, slug, url_prefix, noindex, show_date, is_testing FROM categories WHERE slug IN ({$in}) ORDER BY id");
        $q->execute(self::CATEGORY_SLUGS);
        return $q->fetchAll();
    }

    // ---- Design system parsing --------------------------------------------------

    private static function dom(): ?\DOMXPath
    {
        static $x = null;
        if ($x === null) {
            $html = @file_get_contents(BASE_PATH . '/design/design-system.html');
            if (!$html) {
                return null;
            }
            $doc = new \DOMDocument();
            libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            $x = new \DOMXPath($doc);
        }
        return $x;
    }

    private static function designText(): string
    {
        $x = self::dom();
        if (!$x) {
            return '(design system not available)';
        }
        $out = [];
        foreach (self::SECTIONS as $id) {
            $node = $x->query("//*[@id='{$id}']")->item(0);
            if (!$node) {
                continue;
            }
            $out[] = self::toMarkdown($node, 3); // live demos (.ds-example) are skipped, explanations kept
        }
        return trim(implode("\n\n", $out));
    }

    /** All documented components: id, title, status, description (and HTML examples when $withHtml). */
    public static function components(bool $withHtml = false, ?string $only = null): array
    {
        $x = self::dom();
        if (!$x) {
            return [];
        }
        $out = [];
        foreach ($x->query("//*[starts-with(@id, 'c-')]") as $n) {
            /** @var \DOMElement $n */
            $id = $n->getAttribute('id');
            if ($only !== null && $id !== $only) {
                continue;
            }
            if (in_array($id, ['c-nav', 'c-cookie', 'c-error', 'c-pagination', 'c-breadcrumbs', 'c-postcard', 'c-authors'], true)) {
                continue; // rendered by the CMS itself
            }
            $h = $x->query('.//h3', $n)->item(0);
            $statusNode = $x->query(".//*[contains(@class, 'ds-status')]", $n)->item(0);
            $status = $statusNode ? trim($statusNode->textContent) : 'stable';
            if ($status === 'planned') {
                continue;
            }
            $title = $h ? trim(str_replace($status, '', $h->textContent)) : $id;
            $p = $x->query('./p', $n)->item(0);
            $tags = [];
            $desc = '';
            if ($p) {
                foreach ($x->query(".//*[contains(@class, 'ds-tag')]", $p) as $t) {
                    $tags[] = trim($t->textContent);
                }
                $desc = self::clean($p->textContent);
                foreach ($tags as $t) {
                    $desc = preg_replace('/^\s*' . preg_quote($t, '/') . '/u', '', $desc) ?? $desc;
                }
            }
            $item = ['id' => $id, 'title' => $title, 'status' => $status, 'selectors' => $tags, 'description' => trim($desc)];
            if ($withHtml) {
                $ex = [];
                foreach ($x->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' ds-preview ')]", $n) as $pv) {
                    $html = '';
                    foreach ($pv->childNodes as $c) {
                        $html .= $pv->ownerDocument->saveHTML($c);
                    }
                    $ex[] = trim(str_replace("\u{2014}", '-', $html));
                }
                $item['html'] = $ex;
                $notes = [];
                foreach ($x->query("./p[position() > 1] | ./ul | ./ol", $n) as $more) {
                    $notes[] = self::clean($more->textContent);
                }
                if ($notes) {
                    $item['notes'] = $notes;
                }
            }
            $out[] = $item;
        }
        return $out;
    }

    private static function elementsText(): string
    {
        $lines = ["Components (fetch the markup with `GET /api/v1/elements?id=<id>`, several at once with `?id=c-faq,c-notice`):", ''];
        foreach (self::components() as $c) {
            $lines[] = "- `{$c['id']}` {$c['title']}" . ($c['status'] !== 'stable' ? " ({$c['status']})" : '') . ($c['description'] !== '' ? ': ' . mb_strimwidth($c['description'], 0, 180, '…') : '');
        }
        $lines[] = '';
        $lines[] = 'Markup of the components used most in articles (copy exactly, change only texts, links and images; for others fetch the HTML as above):';
        foreach (self::ARTICLE_COMPONENTS as $id) {
            $c = self::components(true, $id)[0] ?? null;
            if (!$c || empty($c['html'])) continue;
            $lines[] = '';
            $lines[] = "`{$c['id']}` {$c['title']}:";
            $lines[] = '```html';
            $lines[] = $c['html'][0];
            $lines[] = '```';
        }
        $lines[] = '';
        $lines[] = 'Placeholders the CMS expands when the page is shown:';
        foreach (self::placeholders() as $p) {
            $lines[] = "- `{$p['syntax']}` {$p['description']}";
        }
        return implode("\n", $lines);
    }

    /** Placeholders and reusable blocks that can be written into a body. */
    public static function placeholders(): array
    {
        $out = [
            ['syntax' => '{icon:name 24}', 'description' => 'Inline icon from the icon set (sizes 16, 20, 24, 32, 40, 48). Find names with GET /api/v1/icons?q=.'],
            ['syntax' => '{{market:value BTC 0}}', 'description' => 'Live market value (keys BTC, GOLD, SP500, FG, VIX, BTCD, ETH, SOL, BNB; optional decimals). Derived: BTC.sma200, BTC.ratio200, BTC.chg30.'],
            ['syntax' => '{{posts:novice 3}}', 'description' => 'The newest published articles as post cards (category novice, izobrazevalno or all; 1-12 items). On its own line.'],
            ['syntax' => '{{market:date BTC}}', 'description' => 'Date of the latest market value.'],
            ['syntax' => '{{market:source BTC}}', 'description' => 'Source name of a market series (for captions).'],
            ['syntax' => '{{market:table BTC,GOLD 1y indeks}}', 'description' => 'Data table for a chart (period 1m, 3m, 6m, 1y, 3y, 5y; "indeks" = rebased to 100). Put it inside figure.chart, see the Charts section.'],
        ];
        $q = Database::connection()->query("SELECT tkey, name FROM templates WHERE is_active = 1 AND tkey NOT IN ('header','menu','footer','cookie-notice') ORDER BY name");
        foreach ($q->fetchAll() as $t) {
            $out[] = ['syntax' => "{{block:{$t['tkey']}}}", 'description' => "Reusable block \"{$t['name']}\" (managed in Admin → Templates), on its own line."];
        }
        return $out;
    }

    /** Class names defined in the global stylesheet (for warnings about invented classes). */
    public static function knownClasses(): array
    {
        static $set = null;
        if ($set === null) {
            $css = (string) @file_get_contents(BASE_PATH . '/public/assets/css/site.css');
            preg_match_all('/\.(-?[a-zA-Z_][\w-]*)/', $css, $m);
            $set = array_fill_keys($m[1], true);
        }
        return $set;
    }

    // ---- HTML → Markdown (small, for the design-system text) -----------------------

    private static function toMarkdown(\DOMNode $node, int $level): string
    {
        $out = '';
        foreach ($node->childNodes as $c) {
            if ($c instanceof \DOMText) {
                $out .= preg_replace('/\s+/u', ' ', $c->textContent);
                continue;
            }
            if (!$c instanceof \DOMElement) {
                continue;
            }
            $cls = ' ' . $c->getAttribute('class') . ' ';
            if (str_contains($cls, ' ds-example ') || str_contains($cls, ' ds-preview ') || str_contains($cls, ' ds-swatch') && $c->tagName === 'div' && !trim($c->textContent)
                || in_array($c->tagName, ['script', 'style', 'svg', 'img', 'figure', 'canvas', 'button'], true)) {
                continue;
            }
            $inner = fn() => self::toMarkdown($c, $level);
            $out .= match ($c->tagName) {
                'h2' => "\n\n" . str_repeat('#', $level) . ' ' . trim($inner()) . "\n\n",
                'h3' => "\n\n" . str_repeat('#', $level + 1) . ' ' . trim($inner()) . "\n\n",
                'h4' => "\n\n**" . trim($inner()) . "**\n\n",
                'p', 'div', 'section', 'dl' => "\n\n" . trim($inner()) . "\n\n",
                'li' => "\n- " . trim($inner()),
                'ul', 'ol' => "\n" . $inner() . "\n\n",
                'dt' => "\n- **" . trim($inner()) . '**: ',
                'dd' => trim($inner()),
                'code' => '`' . $c->textContent . '`',
                'pre' => "\n\n```\n" . trim($c->textContent) . "\n```\n\n",
                'strong', 'b' => '**' . trim($inner()) . '**',
                'em', 'i' => '*' . trim($inner()) . '*',
                'br' => "\n",
                'table' => "\n\n" . self::table($c) . "\n\n",
                'a' => str_starts_with($h = $c->getAttribute('href'), 'http') ? trim($inner()) . " ({$h})" : $inner(),
                default => $inner(),
            };
        }
        $out = preg_replace("/[ \t]+\n/", "\n", $out) ?? $out;
        return preg_replace("/\n{3,}/", "\n\n", $out) ?? $out;
    }

    private static function table(\DOMElement $t): string
    {
        $rows = [];
        foreach ($t->getElementsByTagName('tr') as $i => $tr) {
            $cells = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof \DOMElement && in_array($td->tagName, ['td', 'th'], true)) {
                    $cells[] = str_replace('|', '/', self::clean($td->textContent));
                }
            }
            $rows[] = '| ' . implode(' | ', $cells) . ' |';
            if ($i === 0) {
                $rows[] = '|' . str_repeat('---|', count($cells));
            }
        }
        return implode("\n", $rows);
    }

    private static function clean(string $s): string
    {
        return trim(str_replace("\u{2014}", '-', preg_replace('/\s+/u', ' ', $s) ?? $s));
    }
}
