<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;

/**
 * Reader feedback under articles: like (1) / dislike (-1). Decision 14. 12. 2026: counts are shown only in the admin
 * (content list, edit page, Statistics); no cookie: the voter is the daily visitor hash from Stats (the IP is stored too), and the
 * browser remembers its own vote in localStorage so the buttons show it again. One vote per article, voter and day;
 * voting again changes it, 0 takes it back.
 */
final class Votes
{
    public const MAX_PER_DAY = 100; // votes one voter may cast in a day (more = automated)

    /** @return bool true when the vote was stored */
    public static function record(int $contentId, int $vote, string $ip, string $ua, string $siteHost): bool
    {
        if ($contentId <= 0 || !in_array($vote, [-1, 0, 1], true) || Stats::bot($ua) !== null) {
            return false;
        }
        $db = Database::connection();
        $ok = $db->prepare("SELECT 1 FROM content c JOIN categories cat ON cat.id = c.category_id
                            WHERE c.id = ? AND c.status = 'published' AND c.published_at <= UTC_TIMESTAMP() AND cat.show_date = 1");
        $ok->execute([$contentId]);
        if (!$ok->fetchColumn()) {
            return false;
        }
        $day = Stats::today();
        $voter = Stats::visitorHash($ip, $ua, $siteHost);
        if ($vote === 0) {
            $db->prepare('DELETE FROM content_votes WHERE content_id = ? AND day = ? AND voter = ?')->execute([$contentId, $day, $voter]);
            return true;
        }
        $n = $db->prepare('SELECT COUNT(*) FROM content_votes WHERE day = ? AND voter = ?');
        $n->execute([$day, $voter]);
        if ((int) $n->fetchColumn() >= self::MAX_PER_DAY) {
            return false;
        }
        $db->prepare('INSERT INTO content_votes (content_id, day, voter, ip, vote, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())
                      ON DUPLICATE KEY UPDATE vote = VALUES(vote), ip = VALUES(ip)')->execute([$contentId, $day, $voter, mb_substr($ip, 0, 45) ?: null, $vote]);
        return true;
    }

    /**
     * Likes and dislikes per content id (all time).
     * @param list<int> $ids
     * @return array<int, array{likes: int, dislikes: int}>
     */
    public static function counts(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $q = Database::connection()->prepare("SELECT content_id, SUM(vote = 1) AS likes, SUM(vote = -1) AS dislikes FROM content_votes WHERE content_id IN ({$in}) GROUP BY content_id");
        $q->execute($ids);
        $out = [];
        foreach ($q->fetchAll() as $r) {
            $out[(int) $r['content_id']] = ['likes' => (int) $r['likes'], 'dislikes' => (int) $r['dislikes']];
        }
        return $out;
    }

    /** Articles that got votes in a Statistics period, most votes first. */
    public static function top(string $period, int $limit = 20): array
    {
        [$from, $to] = Stats::range($period);
        $w = ['1=1'];
        $a = [];
        if ($from) { $w[] = 'v.day >= ?'; $a[] = $from; }
        if ($to) { $w[] = 'v.day <= ?'; $a[] = $to; }
        $q = Database::connection()->prepare(
            'SELECT c.id, c.title, c.path, u.name AS author, SUM(v.vote = 1) AS likes, SUM(v.vote = -1) AS dislikes
             FROM content_votes v JOIN content c ON c.id = v.content_id LEFT JOIN users u ON u.id = c.author_id
             WHERE ' . implode(' AND ', $w) . ' GROUP BY c.id, c.title, c.path, u.name ORDER BY COUNT(*) DESC, likes DESC LIMIT ' . max(1, min(100, $limit)));
        $q->execute($a);
        return $q->fetchAll();
    }

    /** "80 % liked" or "-" */
    public static function share(int $likes, int $dislikes): string
    {
        $t = $likes + $dislikes;
        return $t ? round($likes / $t * 100) . ' %' : '-';
    }
}
