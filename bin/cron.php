<?php
declare(strict_types=1);
/**
 * Scheduled jobs. Run every 5 minutes on the server:
 *   *\/5 * * * *  php /path/to/inc.si/bin/cron.php >/dev/null 2>&1
 * DDEV: runs inside the web container (.ddev/config.yaml web_extra_daemons: cron loop).
 * Jobs: refresh live market data every 3 h (App\Cms\MarketData) and Tržni semafor every 6 h (App\Cms\Semafor\Updater → Content → Data); hourly OAuth cleanup (MCP connections) and 404 hits older than 30 days; retry form submissions for the central lead system.
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

$lock = fopen(BASE_PATH . '/storage/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0); // previous run still busy
}
$m = App\Cms\MarketData::updateIfDue(); // live market data (graf.incrementum.si + fallbacks), every 3 h
if ($m && (!$m['ok'] || in_array('-v', $argv, true))) {
    echo gmdate('Y-m-d H:i') . " UTC market data:\n  " . implode("\n  ", $m['log']) . "\n";
}
try {
    $s = App\Cms\Semafor\Updater::updateIfDue(); // Tržni semafor: 23 indicators + temperatures, every 6 h
} catch (\Throwable $e) { // never stop the jobs below (lead system retries)
    $s = ['ok' => false, 'log' => [$e->getMessage()]];
    App\Core\Settings::save(['semafor_last_run' => gmdate('Y-m-d H:i:s'), 'semafor_log' => 'FAILED: ' . $e->getMessage()]);
}
if ($s && (!$s['ok'] || in_array('-v', $argv, true))) {
    echo gmdate('Y-m-d H:i') . " UTC semafor:\n  " . implode("\n  ", $s['log']) . "\n";
}
$w = App\Cms\LeadWebhook::retryDue(); // form submissions the central lead system did not accept yet
if (array_sum($w) > 0) {
    echo gmdate('Y-m-d H:i') . " UTC lead webhook retries: {$w['sent']} sent, {$w['failed']} failed\n";
}
if ((int) gmdate('i') < 5) {
    App\Cms\OAuth::cleanup(); // hourly: expired MCP connection codes and tokens
    App\Core\NotFoundLogger::purgeHits(); // hourly: 404 hits (IP addresses) older than 30 days
}
App\Core\Settings::save(['cron_last_run' => gmdate('Y-m-d H:i:s')]);
