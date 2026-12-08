<?php
declare(strict_types=1);
/**
 * Make older Media images web-ready (same rules as on upload, Settings → Media): JPG/PNG → WebP,
 * scaled to the maximum width. The media row keeps its id, so featured images, OG images and avatars
 * keep working; every text reference to the old path (content, templates, settings, categories,
 * automations) is rewritten. Originals are moved to /uploads/originals/YYYY/MM/<name>-<random>.<ext> (linked from Admin → Media), never deleted.
 *
 *   php bin/optimize-images.php              dry run: list what would change
 *   php bin/optimize-images.php --apply      do it
 *   options: --min-kb=300 (only files above this size, default 0 = all JPG/PNG + oversize WebP), --id=123
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
App\Core\Config::load(BASE_PATH . '/config/config.php');

use App\Cms\ImageOptimizer;
use App\Core\Database;

$apply = in_array('--apply', $argv, true);
$minKb = 0;
$onlyId = null;
foreach ($argv as $a) {
    if (preg_match('/^--min-kb=(\d+)$/', $a, $m)) $minKb = (int) $m[1];
    if (preg_match('/^--id=(\d+)$/', $a, $m)) $onlyId = (int) $m[1];
}

$db = Database::connection();
$rows = $db->query("SELECT * FROM media WHERE kind = 'image' ORDER BY id")->fetchAll();
// Text columns that may contain /uploads/… paths.
$targets = [['content', 'id', ['body', 'excerpt', 'css', 'js']], ['templates', 'id', ['body', 'data']],
            ['settings', 'name', ['value']], ['categories', 'id', ['description']], ['email_automation_steps', 'id', ['body']]];

$before = $after = $n = 0;
foreach ($rows as $m) {
    if ($onlyId && (int) $m['id'] !== $onlyId) continue;
    $abs = BASE_PATH . '/public' . $m['path'];
    if (!is_file($abs) || !ImageOptimizer::needs($m['mime'], (int) $m['width']) || filesize($abs) < $minKb * 1024) continue;

    $tmp = sys_get_temp_dir() . '/opt-' . $m['id'] . '.webp';
    [$ok, $w, $h, $err] = ImageOptimizer::toWebp($abs, $tmp);
    if (!$ok) { echo "#{$m['id']} {$m['path']}: FAILED {$err}\n"; continue; }
    $old = filesize($abs);
    $new = filesize($tmp);
    if ($new >= $old && $w >= (int) $m['width']) { @unlink($tmp); continue; } // no gain

    $dir = dirname($m['path']);
    $base = pathinfo($m['path'], PATHINFO_FILENAME);
    $name = "{$base}.webp";
    for ($i = 2; file_exists(BASE_PATH . "/public{$dir}/{$name}") && "{$dir}/{$name}" !== $m['path']; $i++) $name = "{$base}-{$i}.webp";
    $newPath = "{$dir}/{$name}";
    printf("#%d %s  %s → %s  %dx%d → %dx%d\n", $m['id'], $m['path'], kb($old), kb($new), $m['width'], $m['height'], $w, $h);
    $before += $old; $after += $new; $n++;

    if (!$apply) { @unlink($tmp); continue; }
    $dest = BASE_PATH . "/public{$newPath}";
    rename($tmp, $dest) || copy($tmp, $dest);
    chmod($dest, 0644);
    $db->prepare("UPDATE media SET path = ?, mime = 'image/webp', size = ?, width = ?, height = ?, original_name = ? WHERE id = ?")
       ->execute([$newPath, $new, $w, $h, mb_substr(pathinfo($m['original_name'], PATHINFO_FILENAME) . '.webp', 0, 255), $m['id']]);
    // Rewrite references: exact path only (followed by a non-path character), so foo.png never touches foo.png-2.
    $re = '#' . preg_quote($m['path'], '#') . '(?![\w.-])#';
    foreach ($targets as [$table, $pk, $cols]) {
        foreach ($cols as $col) {
            $q = $db->prepare("SELECT `{$pk}`, `{$col}` FROM `{$table}` WHERE `{$col}` LIKE ?");
            $q->execute(['%' . $m['path'] . '%']);
            foreach ($q->fetchAll() as $r) {
                $val = preg_replace($re, $newPath, (string) $r[$col]);
                if ($val !== $r[$col]) {
                    $db->prepare("UPDATE `{$table}` SET `{$col}` = ? WHERE `{$pk}` = ?")->execute([$val, $r[$pk]]);
                }
            }
        }
    }
    // Keep the original under /uploads/originals/ with a random name (linked from Admin → Media).
    $orig = App\Cms\MediaLibrary::storeOriginal($abs, $base, strtolower(pathinfo($m['path'], PATHINFO_EXTENSION)), false, true);
    if ($orig) {
        $db->prepare('UPDATE media SET original_path = ?, original_size = ? WHERE id = ?')->execute([$orig, $old, $m['id']]);
    }
}
printf("%s%d images: %s → %s\n", $apply ? '' : '[dry run] ', $n, kb($before), kb($after));

function kb(int $b): string
{
    return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' KB';
}
