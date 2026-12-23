<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Redirects;
use App\Core\Slug;

/**
 * Authors = users with a public profile page (content item in the "Avtorji" category, linked by users.profile_content_id).
 * The profile header (photo, name, title, short bio) and the author's articles are rendered by the CMS;
 * the page body holds the longer "about" text and is edited like any other page.
 */
final class Authors
{
    public const CATEGORY_SLUG = 'avtorji';

    public static function category(): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM categories WHERE slug = ?');
        $s->execute([self::CATEGORY_SLUG]);
        return $s->fetch() ?: null;
    }

    /** All users, for author pickers. */
    public static function options(): array
    {
        return Database::connection()->query('SELECT id, name, email, role FROM users ORDER BY is_organization, name')->fetchAll();
    }

    /** Authors with a published profile page, for /avtorji. People first, then the company; by surname. */
    public static function published(): array
    {
        $rows = Database::connection()->query(
            "SELECT u.id, u.name, u.job_title, u.bio, u.is_organization, c.path, m.path AS image, m.alt AS image_alt,
                    (SELECT COUNT(*) FROM content a JOIN categories ac ON ac.id = a.category_id AND ac.is_testing = 0
                      WHERE a.author_id = u.id AND a.id <> c.id AND a.status = 'published'
                        AND a.published_at <= UTC_TIMESTAMP()) AS items
             FROM users u JOIN content c ON c.id = u.profile_content_id
             LEFT JOIN media m ON m.id = u.avatar_media_id
             WHERE c.status = 'published' AND c.published_at <= UTC_TIMESTAMP()"
        )->fetchAll();
        $key = static fn(array $a) => [(int) $a['is_organization'], self::surname((string) $a['name'])];
        usort($rows, static fn($a, $b) => $key($a) <=> $key($b));
        return $rows;
    }

    /** The user whose profile page this is, with photo, or null for any other content. */
    public static function forProfile(int $contentId): ?array
    {
        $s = Database::connection()->prepare(
            'SELECT u.id, u.name, u.job_title, u.bio, u.is_organization, u.contact_enabled, u.contact, m.path AS image, m.alt AS image_alt, m.width, m.height
             FROM users u LEFT JOIN media m ON m.id = u.avatar_media_id WHERE u.profile_content_id = ?'
        );
        $s->execute([$contentId]);
        return $s->fetch() ?: null;
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : mb_substr($parts[0] ?? '', 1, 1);
        return mb_strtoupper($first . $last);
    }

    private static function surname(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [''];
        return mb_strtolower(end($parts) . ' ' . $name);
    }

    /**
     * Create the profile page for a user (if missing). New pages are published right away.
     * @return int content id
     */
    public static function ensureProfile(int $userId, string $body = ''): int
    {
        $db = Database::connection();
        $u = $db->prepare('SELECT * FROM users WHERE id = ?');
        $u->execute([$userId]);
        $user = $u->fetch();
        if (!$user) {
            throw new \RuntimeException("User {$userId} not found.");
        }
        if ($user['profile_content_id']) {
            return (int) $user['profile_content_id'];
        }
        $cat = self::category() ?? throw new \RuntimeException('Category "Avtorji" is missing (run migrations).');
        $name = (string) ($user['name'] ?: 'Avtor');
        $slug = ContentRepo::uniqueSlug($cat, Slug::make($name) ?: 'avtor', null);
        $path = ContentRepo::buildPath($cat, $slug);
        $db->prepare(
            "INSERT INTO content (category_id, title, slug, path, excerpt, body, status, meta_description, robots, featured_media_id, published_at, author_id)
             VALUES (?, ?, ?, ?, ?, ?, 'published', ?, 'inherit', ?, UTC_TIMESTAMP(), NULL)"
        )->execute([$cat['id'], $name, $slug, $path, $user['bio'], $body, mb_substr((string) $user['bio'], 0, 400), $user['avatar_media_id']]);
        $id = (int) $db->lastInsertId();
        $db->prepare('UPDATE users SET profile_content_id = ? WHERE id = ?')->execute([$id, $userId]);
        $db->prepare('DELETE FROM redirects WHERE source_path = ?')->execute([$path]);
        ContentRepo::syncMediaUsage($id, $user['avatar_media_id'] ? (int) $user['avatar_media_id'] : null, $body);
        return $id;
    }

    /** Keep the profile page's title, lead and social image in step with the user record. */
    public static function syncProfile(int $userId): void
    {
        $db = Database::connection();
        $s = $db->prepare('SELECT u.name, u.bio, u.avatar_media_id, c.id, c.body FROM users u JOIN content c ON c.id = u.profile_content_id WHERE u.id = ?');
        $s->execute([$userId]);
        if (!$row = $s->fetch()) {
            return;
        }
        $db->prepare('UPDATE content SET title = ?, excerpt = ?, meta_description = ?, featured_media_id = ? WHERE id = ?')
           ->execute([$row['name'] ?: 'Avtor', $row['bio'], mb_substr((string) $row['bio'], 0, 400), $row['avatar_media_id'], $row['id']]);
        ContentRepo::syncMediaUsage((int) $row['id'], $row['avatar_media_id'] ? (int) $row['avatar_media_id'] : null, (string) $row['body']);
    }

    /**
     * Delete a user: their content moves to $successorId, their profile page is removed and its URL
     * redirects (301) to /avtorji. Runs in one transaction.
     * @return array{moved: int, profile: ?string} number of moved items, removed profile path
     */
    public static function deleteUser(int $userId, ?int $successorId): array
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $s = $db->prepare('SELECT u.profile_content_id, c.path, c.status FROM users u LEFT JOIN content c ON c.id = u.profile_content_id WHERE u.id = ?');
            $s->execute([$userId]);
            $row = $s->fetch() ?: ['profile_content_id' => null, 'path' => null, 'status' => null];
            $profileId = (int) $row['profile_content_id'];

            $moved = 0;
            if ($successorId) {
                $m = $db->prepare('UPDATE content SET author_id = ? WHERE author_id = ? AND id <> ?');
                $m->execute([$successorId, $userId, $profileId]);
                $moved = $m->rowCount();
            }
            if ($profileId) {
                $db->prepare('UPDATE users SET profile_content_id = NULL WHERE id = ?')->execute([$userId]);
                $db->prepare('DELETE FROM content WHERE id = ?')->execute([$profileId]);
                if ($row['status'] === 'published') {
                    $db->prepare('DELETE FROM redirects WHERE source_path = ?')->execute([$row['path']]);
                    $db->prepare('INSERT INTO redirects (source_path, target_url, status_code, is_auto) VALUES (?, ?, 301, 0)')
                       ->execute([$row['path'], '/' . self::CATEGORY_SLUG]);
                }
            }
            $db->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        if ($profileId) {
            PageAssets::purge($profileId);
        }
        return ['moved' => $moved, 'profile' => $profileId ? $row['path'] : null];
    }
}
