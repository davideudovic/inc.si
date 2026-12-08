<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\Settings;
use App\Core\Slug;

final class MediaLibrary
{
    /** extension => mime. SVG is intentionally excluded (can carry scripts). */
    public const ALLOWED = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif', 'avif' => 'image/avif',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'pdf' => 'application/pdf', // kind "document": linked from content (downloads), never embedded
    ];
    public const MAX_BYTES = 50 * 1024 * 1024;

    /** @return array{0: ?int, 1: ?string} [media id, error] */
    public static function upload(array $file, ?int $userId, ?int $categoryId = null): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return [null, 'Upload failed (error code ' . ($file['error'] ?? '?') . ').'];
        }
        return self::store($file, $userId, true, $categoryId);
    }

    /** @return list<array{id:int,name:string,slug:string,items:int}> */
    public static function categories(): array
    {
        return Database::connection()->query(
            'SELECT c.id, c.name, c.slug, c.sort_order, (SELECT COUNT(*) FROM media m WHERE m.category_id = c.id) AS items
             FROM media_categories c ORDER BY c.sort_order, c.name'
        )->fetchAll();
    }

    public static function validCategory(?int $id): ?int
    {
        if (!$id) {
            return null;
        }
        $s = Database::connection()->prepare('SELECT id FROM media_categories WHERE id = ?');
        $s->execute([$id]);
        return $s->fetchColumn() ? $id : null;
    }

    /** Import a file already on disk (CLI imports). The source file is copied, not moved. */
    public static function import(string $path, string $name, string $alt = '', ?int $userId = null, ?int $categoryId = null): array
    {
        if (!is_file($path)) {
            return [null, "File not found: {$path}"];
        }
        [$id, $err] = self::store(['name' => $name, 'tmp_name' => $path, 'size' => filesize($path)], $userId, false, $categoryId);
        if ($id && $alt !== '') {
            Database::connection()->prepare('UPDATE media SET alt = ? WHERE id = ?')->execute([$alt, $id]);
        }
        return [$id, $err];
    }

    private static function store(array $file, ?int $userId, bool $isHttpUpload, ?int $categoryId = null): array
    {
        if ($file['size'] > self::MAX_BYTES) {
            return [null, 'File is larger than 50 MB.'];
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!isset(self::ALLOWED[$ext]) || self::ALLOWED[$ext] !== $mime) {
            return [null, "“{$file['name']}”: only JPG, PNG, WebP, GIF, AVIF, MP4, WebM and PDF are allowed."];
        }
        $kind = str_starts_with($mime, 'image/') ? 'image' : ($mime === 'application/pdf' ? 'document' : 'video');
        if (($bad = CodeGuard::file($file['tmp_name'], $mime)) !== null) {
            return [null, "“{$file['name']}”: {$bad}"];
        }
        $width = $height = null;
        if ($kind === 'image') {
            $info = @getimagesize($file['tmp_name']);
            if (!$info) {
                return [null, "“{$file['name']}” is not a valid image."];
            }
            [$width, $height] = $info;
            // Web-ready by default (Settings → Media): JPG/PNG → WebP, scaled to the maximum width. Kept only if it helps;
            // the untouched upload is kept under /uploads/originals/ (see storeOriginal()).
            if (ImageOptimizer::needs($mime, $width)) {
                $tmp = tempnam(sys_get_temp_dir(), 'img') . '.webp';
                [$ok, $w, $h] = ImageOptimizer::toWebp($file['tmp_name'], $tmp);
                if ($ok && is_file($tmp) && (filesize($tmp) < $file['size'] || $w < $width)) {
                    $original = [$file, $ext, $isHttpUpload];
                    $file = ['name' => pathinfo($file['name'], PATHINFO_FILENAME) . '.webp', 'tmp_name' => $tmp, 'size' => filesize($tmp)];
                    [$ext, $mime, $width, $height, $isHttpUpload] = ['webp', 'image/webp', $w, $h, false];
                    $cleanup = $tmp;
                } elseif (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        // SEO-friendly file name derived from the original, made unique.
        $dir = '/uploads/' . gmdate('Y/m');
        $abs = BASE_PATH . '/public' . $dir;
        if (!is_dir($abs) && !mkdir($abs, 0775, true) && !is_dir($abs)) {
            return [null, 'Could not create upload directory.'];
        }
        $name = Slug::make(pathinfo($file['name'], PATHINFO_FILENAME)) ?: 'file';
        $target = "{$name}.{$ext}";
        for ($i = 2; file_exists("{$abs}/{$target}"); $i++) {
            $target = "{$name}-{$i}.{$ext}";
        }
        $ok = $isHttpUpload ? move_uploaded_file($file['tmp_name'], "{$abs}/{$target}") : copy($file['tmp_name'], "{$abs}/{$target}");
        if (!$ok) {
            return [null, 'Could not store the file.'];
        }
        chmod("{$abs}/{$target}", 0644);
        if (isset($cleanup)) {
            @unlink($cleanup);
        }
        $origPath = $origSize = null;
        if (isset($original)) {
            [$of, $oext, $oHttp] = $original;
            $origPath = self::storeOriginal($of['tmp_name'], $name, $oext, $oHttp);
            $origSize = $origPath ? (int) $of['size'] : null;
        }

        $db = Database::connection();
        $db->prepare('INSERT INTO media (path, original_path, original_size, original_name, mime, kind, category_id, size, width, height, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
           ->execute(["{$dir}/{$target}", $origPath, $origSize, mb_substr($file['name'], 0, 255), $mime, $kind, self::validCategory($categoryId), $file['size'], $width, $height, $userId]);
        $newId = (int) $db->lastInsertId();
        if ($kind === 'image' && $width) {
            ResponsiveImages::generate("{$dir}/{$target}", (int) $width); // smaller copies for srcset
        }
        return [$newId, null];
    }

    /**
     * Keep an untouched original next to its web-ready copy: /uploads/originals/YYYY/MM/<name>-<random>.<ext>.
     * The random part means a visitor cannot reach it by editing the public URL. @return public path or null
     */
    public static function storeOriginal(string $src, string $name, string $ext, bool $isHttpUpload = false, bool $move = false): ?string
    {
        $dir = '/uploads/originals/' . gmdate('Y/m');
        $abs = BASE_PATH . '/public' . $dir;
        if (!is_dir($abs) && !mkdir($abs, 0775, true) && !is_dir($abs)) {
            return null;
        }
        $target = "{$name}-" . bin2hex(random_bytes(8)) . ".{$ext}";
        $ok = $isHttpUpload ? move_uploaded_file($src, "{$abs}/{$target}") : ($move ? rename($src, "{$abs}/{$target}") : copy($src, "{$abs}/{$target}"));
        if (!$ok) {
            return null;
        }
        chmod("{$abs}/{$target}", 0644);
        return "{$dir}/{$target}";
    }

    public static function find(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM media WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** Content items + settings that reference this media item. */
    public static function usage(int $id): array
    {
        $s = Database::connection()->prepare(
            'SELECT u.context, c.id, c.title, c.path, c.status FROM media_usage u
             JOIN content c ON c.id = u.content_id WHERE u.media_id = ? ORDER BY c.title'
        );
        $s->execute([$id]);
        $rows = $s->fetchAll();
        $t = Database::connection()->prepare(
            'SELECT id, name, body, data FROM templates WHERE body LIKE ? OR JSON_UNQUOTE(JSON_EXTRACT(data, "$.logo_media_id")) = ?'
        );
        $m = self::find($id);
        $t->execute(['%' . ($m['path'] ?? '#none#') . '%', (string) $id]);
        foreach ($t->fetchAll() as $tpl) {
            $rows[] = ['context' => 'template', 'id' => (int) $tpl['id'], 'title' => $tpl['name'], 'path' => null, 'status' => null];
        }
        $a = Database::connection()->prepare('SELECT id, name, email FROM users WHERE avatar_media_id = ?');
        $a->execute([$id]);
        foreach ($a->fetchAll() as $u) {
            $rows[] = ['context' => 'user', 'id' => (int) $u['id'], 'title' => 'Photo of ' . ($u['name'] ?: $u['email']), 'path' => null, 'status' => null];
        }
        foreach (['default_og_media_id' => 'Default social image', 'org_logo_media_id' => 'Organization logo'] as $key => $label) {
            if ((string) Settings::get($key) === (string) $id) {
                $rows[] = ['context' => 'settings', 'id' => null, 'title' => $label, 'path' => null, 'status' => null];
            }
        }
        return $rows;
    }

    public static function delete(int $id): void
    {
        $m = self::find($id);
        if (!$m) {
            return;
        }
        Database::connection()->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
        ResponsiveImages::deleteVariants((string) $m['path']);
        $root = realpath(BASE_PATH . '/public/uploads');
        foreach (array_filter([$m['path'], $m['original_path'] ?? null]) as $p) {
            $file = realpath(BASE_PATH . '/public' . $p);
            if ($file && $root && str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
                unlink($file);
            }
        }
    }

    /**
     * Front-end render helper: fill alt text of <img data-media-id="N"> from the library,
     * so editing alt in Media updates every place the image is used.
     */
    public static function applyAltText(string $html): string
    {
        if (!preg_match_all('/data-media-id="(\d+)"/', $html, $m)) {
            return $html;
        }
        $ids = array_unique(array_map('intval', $m[1]));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $s = Database::connection()->prepare("SELECT id, alt FROM media WHERE id IN ($in)");
        $s->execute($ids);
        $alts = $s->fetchAll(\PDO::FETCH_KEY_PAIR);

        return preg_replace_callback('/<img\b[^>]*>/i', static function ($tag) use ($alts) {
            if (!preg_match('/data-media-id="(\d+)"/', $tag[0], $id) || !isset($alts[(int) $id[1]])) {
                return $tag[0];
            }
            $alt = 'alt="' . htmlspecialchars($alts[(int) $id[1]], ENT_QUOTES, 'UTF-8') . '"';
            $t = preg_replace('/\salt="[^"]*"/i', '', $tag[0]);
            return preg_replace('/^<img/i', '<img ' . $alt, $t);
        }, $html);
    }
}
