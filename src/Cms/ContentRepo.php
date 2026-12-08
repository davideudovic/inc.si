<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Redirects;
use App\Core\Slug;

final class ContentRepo
{
    public static function find(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM content WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function category(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM categories WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function categories(): array
    {
        return Database::connection()->query(
            'SELECT c.*, (SELECT COUNT(*) FROM content WHERE category_id = c.id) AS items
             FROM categories c ORDER BY sort_order, name'
        )->fetchAll();
    }

    /** URL of an item: parent's path + slug for a child, otherwise category prefix + slug. */
    public static function buildPath(array $category, string $slug, ?int $parentId = null): string
    {
        if ($parentId && ($parent = self::find($parentId))) {
            return Slug::path($parent['path'], $slug);
        }
        return Slug::path($category['url_prefix'], $slug);
    }

    public static function pathTaken(string $path, ?int $exceptId = null): bool
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM content WHERE path = ? AND id <> ?');
        $s->execute([$path, $exceptId ?? 0]);
        return (int) $s->fetchColumn() > 0;
    }

    public static function uniqueSlug(array $category, string $slug, ?int $exceptId = null, ?int $parentId = null): string
    {
        $base = $slug;
        $n = 2;
        while (self::pathTaken(self::buildPath($category, $slug, $parentId), $exceptId)) {
            $slug = $base . '-' . $n++;
        }
        return $slug;
    }

    /** IDs of all children, grandchildren, ... of an item (cycle guard for the parent picker). */
    public static function descendantIds(int $id): array
    {
        $db = Database::connection();
        $all = [];
        $level = [$id];
        while ($level) {
            $in = implode(',', array_map('intval', $level));
            $level = $db->query("SELECT id FROM content WHERE parent_id IN ({$in})")->fetchAll(\PDO::FETCH_COLUMN);
            $level = array_values(array_diff(array_map('intval', $level), $all, [$id]));
            $all = [...$all, ...$level];
        }
        return $all;
    }

    /** Ancestors from the top down: [['id','title','path','status'], ...]. */
    public static function ancestors(int $id): array
    {
        $db = Database::connection();
        $out = [];
        $seen = [$id => true];
        $q = $db->prepare('SELECT p.id, p.title, p.path, p.status, p.parent_id FROM content c JOIN content p ON p.id = c.parent_id WHERE c.id = ?');
        $cur = $id;
        while ($q->execute([$cur]) && ($row = $q->fetch()) && !isset($seen[(int) $row['id']])) {
            $seen[(int) $row['id']] = true;
            array_unshift($out, $row);
            $cur = (int) $row['id'];
        }
        return $out;
    }

    /** Parent picker: every item except $exceptId and its descendants, as [id, title, path, category]. */
    public static function parentOptions(?int $exceptId): array
    {
        $exclude = $exceptId ? [$exceptId, ...self::descendantIds($exceptId)] : [];
        $rows = Database::connection()->query(
            'SELECT c.id, c.title, c.path, c.status, cat.name AS category FROM content c JOIN categories cat ON cat.id = c.category_id ORDER BY c.path'
        )->fetchAll();
        return array_values(array_filter($rows, static fn($r) => !in_array((int) $r['id'], $exclude, true)));
    }

    /** After an item's URL changed: recompute its descendants' paths (301s for published ones). */
    public static function rebuildChildPaths(int $parentId): void
    {
        $db = Database::connection();
        $parent = self::find($parentId);
        if (!$parent) {
            return;
        }
        $rows = $db->prepare('SELECT c.id, c.slug, c.path, c.status, c.category_id FROM content c WHERE c.parent_id = ?');
        $rows->execute([$parentId]);
        $upd = $db->prepare('UPDATE content SET slug = ?, path = ? WHERE id = ?');
        foreach ($rows->fetchAll() as $r) {
            $cat = self::category((int) $r['category_id']);
            $slug = self::uniqueSlug($cat, $r['slug'], (int) $r['id'], $parentId);
            $new = self::buildPath($cat, $slug, $parentId);
            if ($new !== $r['path']) {
                $upd->execute([$slug, $new, $r['id']]);
                if ($r['status'] === 'published') {
                    Redirects::auto($r['path'], $new);
                }
                PageAssets::purge((int) $r['id']);
                self::rebuildChildPaths((int) $r['id']);
            }
        }
    }

    /** After a category prefix change: recompute paths and add 301s for published items. */
    public static function rebuildCategoryPaths(int $categoryId): void
    {
        $db = Database::connection();
        $cat = self::category($categoryId);
        $rows = $db->prepare('SELECT id, slug, path, status FROM content WHERE category_id = ? AND parent_id IS NULL'); // children follow their parent
        $rows->execute([$categoryId]);
        $upd = $db->prepare('UPDATE content SET slug = ?, path = ? WHERE id = ?');
        foreach ($rows->fetchAll() as $r) {
            $slug = self::uniqueSlug($cat, $r['slug'], (int) $r['id']);
            $new = self::buildPath($cat, $slug);
            if ($new !== $r['path']) {
                $upd->execute([$slug, $new, $r['id']]);
                if ($r['status'] === 'published') {
                    Redirects::auto($r['path'], $new);
                }
                self::rebuildChildPaths((int) $r['id']);
            }
        }
    }

    /** Re-index which media items a content item uses (featured image + <img>/<video> in body). */
    /**
     * Follow-up after content changed outside the editor form (API, approving API changes): redirect from the old URL,
     * child paths, clean redirects/404 log for a published URL, media usage, page asset cache.
     */
    public static function afterChange(int $id, array $f, ?array $old): void
    {
        $db = Database::connection();
        if ($old && $old['status'] === 'published' && $old['path'] !== $f['path']) {
            \App\Core\Redirects::auto($old['path'], $f['path']);
        }
        if ($old && $old['path'] !== $f['path']) {
            self::rebuildChildPaths($id);
        }
        if ($f['status'] === 'published') {
            $db->prepare('DELETE FROM redirects WHERE source_path = ?')->execute([$f['path']]);
            $db->prepare('DELETE FROM not_found_log WHERE path = ?')->execute([$f['path']]);
        }
        self::syncMediaUsage($id, $f['featured_media_id'] ? (int) $f['featured_media_id'] : null, (string) $f['body']);
        PageAssets::purge($id);
    }

    public static function syncMediaUsage(int $contentId, ?int $featuredId, string $body): void
    {
        $db = Database::connection();
        $db->prepare('DELETE FROM media_usage WHERE content_id = ?')->execute([$contentId]);
        $ins = $db->prepare('INSERT IGNORE INTO media_usage (media_id, content_id, context) VALUES (?, ?, ?)');

        if ($featuredId) {
            $ins->execute([$featuredId, $contentId, 'featured']);
        }
        preg_match_all('#/uploads/[^"\'\s?)>]+#', $body, $m);
        $paths = array_unique($m[0]);
        if ($paths) {
            $in = implode(',', array_fill(0, count($paths), '?'));
            $s = $db->prepare("SELECT id FROM media WHERE path IN ($in)");
            $s->execute(array_values($paths));
            foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $mid) {
                $ins->execute([$mid, $contentId, 'body']);
            }
        }
    }
}
