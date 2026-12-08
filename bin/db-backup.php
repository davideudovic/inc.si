<?php
declare(strict_types=1);
/**
 * Database backup to storage/backups/ (not reachable from the web). Keeps the newest 10.
 *   php bin/db-backup.php [label]
 * The deploy workflow runs it before migrations, so a failed deploy can be rolled back:
 *   gunzip < storage/backups/<file>.sql.gz | mysql ...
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

// Credentials go through a temporary option file, never on the command line (visible in the process list).
$cnf = tempnam(sys_get_temp_dir(), 'dbb');
chmod($cnf, 0600);
$q = static fn(string $v): string => '"' . addcslashes($v, "\\\"") . '"';
file_put_contents($cnf, "[client]\nuser=" . $q((string) App\Core\Config::get('db.user'))
    . "\npassword=" . $q((string) App\Core\Config::get('db.pass'))
    . "\nhost=" . $q((string) App\Core\Config::get('db.host'))
    . "\nport=" . (int) App\Core\Config::get('db.port') . "\n");

$cmd = 'mysqldump --defaults-extra-file=' . escapeshellarg($cnf)
    . ' --single-transaction --routines --triggers --no-tablespaces --default-character-set=utf8mb4 '
    . escapeshellarg((string) App\Core\Config::get('db.name'))
    . ' | gzip -9 > ' . escapeshellarg($file) . '; echo ${PIPESTATUS[0]}';
$status = trim((string) shell_exec('bash -c ' . escapeshellarg($cmd)));
unlink($cnf);

if ($status !== '0' || !is_file($file) || filesize($file) < 200) {
    @unlink($file);
    fwrite(STDERR, "Backup failed (mysqldump exit {$status}).\n");
    exit(1);
}
chmod($file, 0600);
echo 'Backup: storage/backups/' . basename($file) . ' (' . round(filesize($file) / 1024) . " KB)\n";

$all = glob($dir . '/*.sql.gz') ?: [];
rsort($all);
foreach (array_slice($all, $keep) as $old) {
    unlink($old);
}
