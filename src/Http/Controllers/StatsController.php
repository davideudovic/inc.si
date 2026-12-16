<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\Stats;

/** Admin → Statistics. */
final class StatsController extends AdminController
{
    public const SECTION = 'stats';

    /** GET stats/active.json: current active users for the dashboard card (refreshed every 30 s). */
    public function active(): void
    {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(Stats::active(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Statistics → Visitors: the latest 100 sessions with their pages. */
    public function visitors(): void
    {
        $this->render('stats/visitors', ['title' => 'Visitors', 'subActive' => 'visitors', 'sessions' => Stats::sessions(100)]);
    }

    /** Statistics → Searches: phrases searched on /iskanje, with the IPs that searched them. */
    public function searches(): void
    {
        $period = array_key_exists($p = (string) ($_GET['period'] ?? ''), Stats::PERIODS) ? $p : '30d';
        $this->render('stats/searches', [
            'title' => 'Searches', 'subActive' => 'searches', 'period' => $period,
            'summary' => \App\Cms\Search::summary($period),
            'phrases' => \App\Cms\Search::topPhrases($period, 50),
            'latest' => \App\Cms\Search::latest($period, 200),
        ]);
    }

    public function index(): void
    {
        $period = array_key_exists($p = (string) ($_GET['period'] ?? ''), Stats::PERIODS) ? $p : '30d';
        $days = Stats::PERIODS[$period][0];
        $day = Stats::singleDay($period);
        $this->render('stats/index', [
            'title' => 'Statistics', 'period' => $period, 'day' => $day,
            'summary' => Stats::summary($period),
            'chart' => $day ? Stats::hourly($day) : ($days <= 90 && $days ? Stats::daily($days) : Stats::daily(min(365, max(30, $days ?: 365)))),
            'votes' => \App\Cms\Votes::top($period),
            'pages' => Stats::topPages($period, 30),
            'sources' => Stats::sources($period),
            'referrers' => Stats::referrers($period),
            'campaigns' => Stats::campaigns($period),
            'devices' => Stats::breakdown($period, 'device'),
            'browsers' => Stats::breakdown($period, 'browser'),
            'systems' => Stats::breakdown($period, 'os'),
            'returning' => Stats::returning($period),
            'bots' => Stats::bots($period),
            'botTotal' => Stats::botTotal($period),
        ]);
    }
}
