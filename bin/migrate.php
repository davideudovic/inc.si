<?php
declare(strict_types=1);
// Usage: ddev exec php bin/migrate.php            (run pending migrations)
//        php bin/migrate.php --pending           (list them only)
// Runs every database/migrations/*.sql file not yet recorded in the `migrations` table.

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

$db = App\Core\Database::connection();
$db->exec('CREATE TABLE IF NOT EXISTS migrations (
    name VARCHAR(190) PRIMARY KEY, ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$done = $db->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(BASE_PATH . '/database/migrations/*.sql');
sort($files);

// --pending: only list migrations that have not run yet (the deploy workflow backs up the database first when there are any).
if (in_array('--pending', $argv, true)) {
    foreach ($files as $file) {
        if (!in_array(basename($file), $done, true)) {
            echo basename($file), "\n";
        }
    }
    exit(0);
}

foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $done, true)) {
        continue;
    }
    foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', file_get_contents($file)))) as $sql) {
        $db->exec($sql);
    }
    $db->prepare('INSERT INTO migrations (name) VALUES (?)')->execute([$name]);
    echo "Migrated: {$name}\n";
}
echo "Done.\n";
