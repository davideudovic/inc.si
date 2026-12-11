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

    public function index(): void
    {
        $period = array_key_exists($p = (string) ($_GET['period'] ?? ''), Stats::PERIODS) ? $p : '30d';
        $days = Stats::PERIODS[$period][0];
        $this->render('stats/index', [
            'title' => 'Statistics', 'period' => $period,
            'summary' => Stats::summary($period),
            'chart' => $days && $days <= 90 ? Stats::daily($days) : Stats::daily(min(365, max(30, $days ?: 365))),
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
