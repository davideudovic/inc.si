<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Stats;
use App\Core\Auth;
use App\Core\Session;

/** Public endpoints the page script calls: POST /stats/hit (a view), POST /stats/time (time on the page), POST /stats/vote (like / dislike). */
final class StatsBeaconController
{
    public function hit(): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $in = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($in) || $this->isAdmin() || !$this->sameSite() || \App\Core\IpRules::isNoTrack()) {
            http_response_code(204);
            exit;
        }
        try {
            $r = Stats::record($in, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_HOST'] ?? ''));
        } catch (\Throwable) {
            $r = null; // statistics never break the page
        }
        if (!$r) {
            http_response_code(204);
            exit;
        }
        header('Content-Type: application/json');
        echo json_encode(['v' => $r[0], 't' => $r[1]]);
        exit;
    }

    public function time(): void
    {
        $in = json_decode(file_get_contents('php://input') ?: '', true);
        if (is_array($in) && !\App\Core\IpRules::isNoTrack()) {
            try {
                Stats::engaged((int) ($in['v'] ?? 0), (string) ($in['t'] ?? ''), (int) ($in['ms'] ?? 0));
            } catch (\Throwable) {
            }
        }
        http_response_code(204);
        exit;
    }

    /** Like / dislike under an article: {c: content id, v: 1 | -1 | 0}. Admins and Notrack offices are accepted but not counted. */
    public function vote(): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $in = json_decode(file_get_contents('php://input') ?: '', true);
        if (is_array($in) && empty($in['wd']) && $this->sameSite() && !$this->isAdmin() && !\App\Core\IpRules::isNoTrack()) {
            try {
                \App\Cms\Votes::record((int) ($in['c'] ?? 0), (int) ($in['v'] ?? 9), (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                    (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_HOST'] ?? ''));
            } catch (\Throwable) {
                // feedback never breaks the page
            }
        }
        http_response_code(204);
        exit;
    }

    /** Signed-in administrators and editors browsing the site are not counted. */
    private function isAdmin(): bool
    {
        if (empty($_COOKIE['inc_admin'])) {
            return false;
        }
        Session::start();
        return Auth::user() !== null;
    }

    /** Only the site's own pages report views (Origin/Referer must be this host when present). */
    private function sameSite(): bool
    {
        $o = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
        return $o === '' || parse_url($o, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '');
    }
}
