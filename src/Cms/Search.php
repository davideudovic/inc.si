<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;
use App\Core\View;

/**
 * Site search (/iskanje): published, indexable content (not noindex, not "Skrite strani"), searched as plain text in PHP.
 *
 *  - Case and diacritics are ignored: "nalozbe" finds "naložbe".
 *  - Every word must appear (AND); a word matches the start of a word in the text, and longer words are shortened
 *    a little first, so Slovenian forms match each other ("naložbah" finds "naložbe", "delnice" finds "delnic").
 *  - Ranking: title > excerpt > body hits; the whole phrase in the title counts extra; newer first on a tie.
 *
 * Plain PHP is enough for a few hundred items (whole site ~0.5 MB of HTML); move to a FULLTEXT index if it grows a lot.
 */
final class Search
{
    public const MAX_QUERY = 100;
    private const MAX_TERMS = 8;

    /** @return list<array{title: string, path: string, category_name: string, show_date: int, published_at: ?string, image: ?string, image_alt: string, snippet: string, score: int}> */
    public static function run(string $query): array
    {
        $stems = self::terms($query);
        $terms = array_map(fn($t) => self::re($t), $stems);
        if (!$terms) {
            return [];
        }
        $rows = Database::connection()->query(
            "SELECT c.title, c.path, c.excerpt, c.body, c.published_at, cat.name AS category_name, cat.show_date, m.path AS image, m.alt AS image_alt
             FROM content c JOIN categories cat ON cat.id = c.category_id LEFT JOIN media m ON m.id = c.featured_media_id
             WHERE c.status = 'published' AND (c.published_at IS NULL OR c.published_at <= UTC_TIMESTAMP())
               AND (c.robots = 'index' OR (c.robots = 'inherit' AND cat.noindex = 0))"
        )->fetchAll();

        $phrase = self::norm(trim(preg_replace('/\s+/u', ' ', $query) ?? ''));
        $out = [];
        foreach ($rows as $r) {
            $text = self::plain((string) $r['body']);
            $title = self::norm($r['title']);
            $excerpt = self::norm((string) $r['excerpt']);
            $body = self::norm($text);
            $score = 0;
            foreach ($terms as $re) {
                $t = preg_match_all($re, $title);
                $e = preg_match_all($re, $excerpt);
                $b = preg_match_all($re, $body);
                if (!$t && !$e && !$b) {
                    continue 2; // every word must appear somewhere
                }
                $score += $t * 10 + min($e, 3) * 4 + min($b, 5);
            }
            if ($phrase !== '' && str_contains($title, $phrase)) {
                $score += 20;
            }
            $source = $text !== '' ? $text : (string) $r['excerpt'];
            $out[] = [
                'title' => $r['title'],
                'path' => $r['path'],
                'category_name' => $r['category_name'],
                'show_date' => (int) $r['show_date'],
                'published_at' => $r['published_at'],
                'image' => $r['show_date'] ? $r['image'] : null, // thumbnails for articles only
                'image_alt' => (string) $r['image_alt'],
                'snippet' => self::snippet((string) ($r['excerpt'] ?: $source), $source, $stems),
                'score' => $score,
            ];
        }
        usort($out, fn($a, $b) => [$b['score'], $b['published_at']] <=> [$a['score'], $a['published_at']]);
        return $out;
    }

    /** Query words → shortened stems of normalised words (unique, at most 8). @return list<string> */
    public static function terms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', self::norm(mb_substr($query, 0, self::MAX_QUERY)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            $len = mb_strlen($w);
            if ($len < 2) {
                continue;
            }
            $stem = $len >= 6 ? mb_substr($w, 0, max(4, $len - 2)) : ($len === 5 ? mb_substr($w, 0, 4) : $w);
            $out[$stem] = true;
        }
        return array_slice(array_keys($out), 0, self::MAX_TERMS);
    }

    /** A stem at the start of a word; $whole also takes the rest of that word (for <mark>). */
    private static function re(string $stem, bool $whole = false): string
    {
        return '/(?<![\p{L}\p{N}])' . preg_quote($stem, '/') . ($whole ? '[\p{L}\p{N}]*' : '') . '/u';
    }

    /** Lower case without diacritics; one character in, one character out (snippet offsets rely on it). */
    public static function norm(string $s): string
    {
        return strtr(mb_strtolower($s), ['č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'd', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }

    /** Visible text of a body: no tags, scripts, styles or {tokens}. */
    public static function plain(string $html): string
    {
        $html = preg_replace(['#<(script|style|template|svg)\b.*?</\1>#is', '/\{(?:posts|market|icon|form|block)[^}]*\}/i'], ' ', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/h\d|/li|/div|/td|/th|/section)\b[^>]*>#i', '$0 ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Escaped HTML: ~200 characters around the first hit in the text (else the start of $fallback), hits in <mark>.
     * @param list<string> $stems
     */
    private static function snippet(string $fallback, string $text, array $stems): string
    {
        $norm = self::norm($text);
        $first = null;
        foreach ($stems as $stem) {
            if (preg_match(self::re($stem), $norm, $m, PREG_OFFSET_CAPTURE)) {
                $pos = mb_strlen(substr($norm, 0, $m[0][1]));
                $first = $first === null ? $pos : min($first, $pos);
            }
        }
        if ($first === null) {
            $text = trim(preg_replace('/\s+/u', ' ', $fallback) ?? $fallback);
            $first = 0;
        }
        $len = mb_strlen($text);
        $start = max(0, $first - 60);
        if ($start > 0 && ($sp = mb_strpos($text, ' ', $start)) !== false && $sp < $first) {
            $start = $sp + 1; // start on a word
        }
        $cut = mb_substr($text, $start, 200);
        if ($start + 200 < $len && ($sp = mb_strrpos($cut, ' ')) !== false && $sp > 120) {
            $cut = mb_substr($cut, 0, $sp);
        }
        // Mark hits: offsets come from the normalised copy, which has the same characters count.
        $n = self::norm($cut);
        $marks = [];
        foreach ($stems as $stem) {
            if (preg_match_all(self::re($stem, true), $n, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[0] as [$word, $byte]) {
                    $marks[mb_strlen(substr($n, 0, $byte))] = mb_strlen($word);
                }
            }
        }
        ksort($marks);
        $html = '';
        $at = 0;
        foreach ($marks as $pos => $l) {
            if ($pos < $at) {
                continue;
            }
            $html .= View::e(mb_substr($cut, $at, $pos - $at)) . '<mark>' . View::e(mb_substr($cut, $pos, $l)) . '</mark>';
            $at = $pos + $l;
        }
        $html .= View::e(mb_substr($cut, $at));
        return ($start > 0 ? '… ' : '') . $html . ($start + mb_strlen($cut) < $len ? ' …' : '');
    }
}
