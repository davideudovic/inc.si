<?php
declare(strict_types=1);

namespace App\Core;

/** Redirect lookup and automatic redirects when content URLs change. */
final class Redirects
{
    public static function normalize(string $path): string
    {
        $path = '/' . ltrim(trim($path), '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public static function find(string $path): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM redirects WHERE source_path = ? LIMIT 1');
        $stmt->execute([self::normalize($path)]);
        return $stmt->fetch() ?: null;
    }

    public static function hit(int $id): void
    {
        Database::connection()->prepare('UPDATE redirects SET hits = hits + 1, last_hit_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
    }

    /** Old URL -> new URL. Also repoints existing redirects to avoid chains and removes loops. */
    public static function auto(string $from, string $to): void
    {
        $db = Database::connection();
        $from = self::normalize($from);
        $to = self::normalize($to);
        if ($from === $to) {
            return;
        }
        $db->prepare('DELETE FROM redirects WHERE source_path = ?')->execute([$to]);
        $db->prepare('UPDATE redirects SET target_url = ? WHERE target_url = ?')->execute([$to, $from]);
        $db->prepare(
            'INSERT INTO redirects (source_path, target_url, status_code, is_auto) VALUES (?, ?, 301, 1)
             ON DUPLICATE KEY UPDATE target_url = VALUES(target_url), status_code = 301'
        )->execute([$from, $to]);
        $db->prepare('DELETE FROM not_found_log WHERE path = ?')->execute([$from]);
    }
}
