<?php
declare(strict_types=1);
// Usage: ddev exec php bin/import-media.php <file> [file name in library] [alt text] [category slug]
// Copies a local file into the media library (same validation as uploads). Prints the new media id.

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

[$_, $file, $name, $alt, $cat] = $argv + [null, null, null, '', ''];
$catId = null;
if ($cat) {
    $q = App\Core\Database::connection()->prepare('SELECT id FROM media_categories WHERE slug = ?');
    $q->execute([$cat]);
    $catId = (int) $q->fetchColumn() ?: null;
}
if (!$file) {
    fwrite(STDERR, "Usage: php bin/import-media.php <file> [name] [alt]\n");
    exit(1);
}
[$id, $err] = App\Cms\MediaLibrary::import($file, $name ?: basename($file), (string) $alt, null, $catId);
if (!$id) {
    fwrite(STDERR, $err . "\n");
    exit(1);
}
echo $id . "\n";
