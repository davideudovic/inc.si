<?php
declare(strict_types=1);
/**
 * Smaller WebP copies of every image in the media library, for srcset (App\Cms\ResponsiveImages).
 * Makes only what is missing or older than its image, so it is quick to run again. The deploy script runs it.
 *   php bin/image-variants.php [--quiet]
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

$quiet = in_array('--quiet', $argv, true);
$rows = App\Core\Database::connection()->query("SELECT path, width FROM media WHERE kind = 'image' AND width > 0 ORDER BY id")->fetchAll();
$made = 0;
foreach ($rows as $r) {
    $n = App\Cms\ResponsiveImages::generate((string) $r['path'], (int) $r['width']);
    $made += $n;
    if ($n && !$quiet) {
        echo "{$r['path']}: {$n}\n";
    }
}
if (!$quiet || $made) {
    echo 'Images: ' . count($rows) . ", variants written: {$made}\n";
}
