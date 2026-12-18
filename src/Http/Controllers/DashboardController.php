<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\MarketData;
use App\Core\Database;
use App\Core\Settings;

final class DashboardController extends AdminController
{
    public const SECTION = 'dashboard';

    public function index(): void
    {
        $db = Database::connection();
        $this->render('dashboard', [
            'title' => 'Dashboard',
            'stats' => $db->query(
                "SELECT (SELECT COUNT(*) FROM content WHERE status = 'published') published,
                        (SELECT COUNT(*) FROM content WHERE status = 'draft') drafts,
                        (SELECT COUNT(*) FROM content WHERE status = 'published' AND (meta_title = '' OR meta_description = '')) seo_missing,
                        (SELECT COUNT(*) FROM media) media,
                        (SELECT COUNT(*) FROM media WHERE kind = 'image' AND alt = '') missing_alt,
                        (SELECT COUNT(*) FROM not_found_log WHERE ignored = 0) open404"
            )->fetch(),
            'recent' => $db->query(
                'SELECT c.id, c.title, c.status, c.updated_at, cat.name category FROM content c
                 JOIN categories cat ON cat.id = c.category_id ORDER BY c.updated_at DESC LIMIT 6'
            )->fetchAll(),
            'top404' => $db->query('SELECT path, hits FROM not_found_log WHERE ignored = 0 ORDER BY hits DESC LIMIT 6')->fetchAll(),
            'approvals' => \App\Cms\Approvals::pending(),
            'traffic' => \App\Cms\Stats::daily(30),
            'active' => \App\Cms\Stats::active(),
            'topWeek' => \App\Cms\Stats::topPages('7d', 5),
            'noindexSite' => Settings::get('discourage_indexing') === '1',
            'noHomepage' => Settings::get('homepage_content_id') === '',
            'market' => MarketData::load(),
            'marketRun' => Settings::get('market_last_run'),
            'marketLog' => Settings::get('market_log'),
        ]);
    }

    /** POST: fetch live market data now (normally bin/cron.php every 3 h). */
    public function refreshMarket(): void
    {
        $this->requireCsrf();
        $r = MarketData::update();
        $back = $this->input('back') === 'data/' ? 'data/' : '';
        $this->redirect($back, $r['ok'] ? 'Market data refreshed.' : null, $r['ok'] ? null : 'Market data not refreshed: ' . implode(' | ', $r['log']));
    }
}
