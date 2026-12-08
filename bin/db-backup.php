<?php
declare(strict_types=1);
/**
 * Database backup to storage/backups/ (not reachable from the web). Keeps the newest 10.
 *   php bin/db-backup.php [label]
 * Pure PHP (PDO + zlib): shared hosting often disables shell_exec/exec, so mysqldump can not be called.
 * The deploy script runs it before migrations and stops when it fails. Restore:
 *   gunzip < storage/backups/<file>.sql.gz | mysql -u <user> -p <database>
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

$keep = 10;
$dir = BASE_PATH . '/storage/backups';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    fwrite(STDERR, "Cannot create {$dir}\n");
    exit(1);
}
$label = preg_replace('/[^a-z0-9-]+/i', '-', $argv[1] ?? 'manual');
$file = $dir . '/' . gmdate('Ymd-His') . "-{$label}.sql.gz";
$tmp = $file . '.part';

try {
    $db = App\Core\Database::connection();
    $db->setAttribute(class_exists(Pdo\Mysql::class) ? Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); // stream big tables
    $gz = gzopen($tmp, 'wb6');
    if ($gz === false) {
        throw new RuntimeException("Cannot write {$tmp}");
    }
    $out = static function (string $s) use ($gz): void {
        if (gzwrite($gz, $s) === false) {
            throw new RuntimeException('Write failed (disk full?)');
        }
    };
    $out("-- inc.si database backup " . gmdate('Y-m-d H:i:s') . " UTC\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET time_zone='+00:00';\n\n");

    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    $rowsTotal = 0;
    foreach ($tables as [$table]) {
        $create = $db->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
        $out("DROP TABLE IF EXISTS `{$table}`;\n{$create};\n");
        $st = $db->query("SELECT * FROM `{$table}`");
        $batch = [];
        $cols = null;
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $cols ??= '(`' . implode('`,`', array_keys($row)) . '`)';
            $batch[] = '(' . implode(',', array_map(static fn($v) => $v === null ? 'NULL' : $db->quote((string) $v), $row)) . ')';
            $rowsTotal++;
            if (count($batch) >= 200) {
                $out("INSERT INTO `{$table}` {$cols} VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        if ($batch) {
            $out("INSERT INTO `{$table}` {$cols} VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        $st->closeCursor();
        $out("\n");
    }
    $out("SET FOREIGN_KEY_CHECKS=1;\n-- end of backup\n");
    gzclose($gz);
    rename($tmp, $file);
    chmod($file, 0600);
} catch (Throwable $e) {
    if (isset($gz) && is_resource($gz)) {
        gzclose($gz);
    }
    @unlink($tmp);
    fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . "\n");
    exit(1);
}

echo 'Backup: storage/backups/' . basename($file) . ' (' . count($tables) . " tables, {$rowsTotal} rows, " . round(filesize($file) / 1024) . " KB)\n";

$all = glob($dir . '/*.sql.gz') ?: [];
rsort($all);
foreach (array_slice($all, $keep) as $old) {
    unlink($old);
}
