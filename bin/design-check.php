<?php
declare(strict_types=1);
// Usage: ddev exec php bin/design-check.php
// Verifies the design system (design/design-system.html) against the real stylesheet (public/assets/css/site.css):
//  1. every token colour (JSON "css" + "hex") equals the CSS custom property  → error on mismatch
//  2. every class used in a component preview exists in site.css             → warning if missing
//  3. no em dash (U+2014) in project files or stored content                  → error
// Exit code 1 on errors, so it can run in CI.

$root = dirname(__DIR__);
$css  = (string) file_get_contents("{$root}/public/assets/css/site.css");
$html = (string) file_get_contents("{$root}/design/design-system.html");
$errors = $warnings = [];

preg_match_all('/(--inc-[\w-]+)\s*:\s*(#[0-9a-fA-F]{6})/', $css, $m, PREG_SET_ORDER);
$vars = [];
foreach ($m as [, $name, $hex]) {
    $vars[$name] = strtoupper($hex);
}

if (!preg_match('#<script type="application/json" id="design-tokens">\s*(\{.*?\})\s*</script>#s', $html, $j)) {
    fwrite(STDERR, "Token JSON not found\n");
    exit(1);
}
$tokens = json_decode($j[1], true, 512, JSON_THROW_ON_ERROR);
$walk = static function (array $node, string $path) use (&$walk, $vars, &$errors) {
    if (isset($node['css'], $node['hex']) && str_starts_with((string) $node['css'], '--inc-')) {
        $cssHex = $vars[$node['css']] ?? null;
        if ($cssHex === null) {
            $errors[] = "{$path}: {$node['css']} not defined in site.css";
        } elseif ($cssHex !== strtoupper($node['hex'])) {
            $errors[] = "{$path}: token {$node['hex']} ≠ site.css {$cssHex} ({$node['css']})";
        }
    }
    foreach ($node as $k => $v) {
        if (is_array($v)) {
            $walk($v, "{$path}.{$k}");
        }
    }
};
$walk($tokens, 'tokens');

// Classes used inside previews (exclude doc chrome ds-*, ApexCharts internals, JS-state classes).
preg_match_all('#<div class="ds-preview[^"]*"[^>]*>(.*?)</div></div>#s', $html, $previews);
$used = [];
foreach ($previews[1] as $p) {
    preg_match_all('/class="([^"]+)"/', $p, $cls);
    foreach ($cls[1] as $list) {
        foreach (preg_split('/\s+/', trim($list)) as $c) {
            if ($c !== '' && !str_starts_with($c, 'ds-') && !str_starts_with($c, 'apexcharts')) {
                $used[$c] = true;
            }
        }
    }
}
foreach (array_keys($used) as $c) {
    if (!preg_match('/\.' . preg_quote($c, '/') . '(?![\w-])/', $css)) {
        $warnings[] = "class .{$c} used in a preview but not styled in site.css";
    }
}

// 3. Typography rule: the em dash (U+2014) is never used, in files or in content stored in the database.
$emDash = "\u{2014}";
$scan = static function (string $dir) use ($root): array {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
    $files = [];
    foreach ($it as $f) {
        if (preg_match('/\.(php|html|css|js|sql|md|txt|json)$/', $f->getFilename()) && $f->getFilename() !== 'OFL.txt') {
            $files[] = $f->getPathname();
        }
    }
    return $files;
};
foreach (['src', 'templates', 'public/assets', 'design', 'database', 'bin', 'storage/import', 'config'] as $dir) {
    if (!is_dir("{$root}/{$dir}")) continue;
    foreach ($scan($dir) as $file) {
        foreach (file($file) ?: [] as $n => $line) {
            if (str_contains($line, $emDash)) {
                $errors[] = 'em dash in ' . substr($file, strlen($root) + 1) . ':' . ($n + 1) . ' (use "-" or "|")';
            }
        }
    }
}
try {
    define('BASE_PATH', $root);
    require_once "{$root}/vendor/autoload.php";
    App\Core\Config::load("{$root}/config/config.php");
    $db = App\Core\Database::connection();
    $checks = [
        'content'    => "SELECT id, title FROM content WHERE CONCAT_WS(' ', title, excerpt, body, meta_title, meta_description) LIKE BINARY ?",
        'templates'  => "SELECT id, name FROM templates WHERE CONCAT_WS(' ', name, body, data) LIKE BINARY ?",
        'media'      => "SELECT id, original_name FROM media WHERE CONCAT_WS(' ', alt, title) LIKE BINARY ?",
        'categories' => "SELECT id, name FROM categories WHERE CONCAT_WS(' ', name, description) LIKE BINARY ?",
        'settings'   => "SELECT 0, name FROM settings WHERE value LIKE BINARY ?",
    ];
    foreach ($checks as $table => $sql) {
        $q = $db->prepare($sql);
        $q->execute(["%{$emDash}%"]);
        foreach ($q->fetchAll(PDO::FETCH_NUM) as [$id, $label]) {
            $errors[] = "em dash in {$table} #{$id} \"{$label}\" (use \"-\" or \"|\")";
        }
    }
} catch (Throwable $e) {
    $warnings[] = 'database not checked for em dashes: ' . $e->getMessage();
}

$version = $tokens['version'] ?? '?';
echo "Design system {$version}: " . count($vars) . " CSS tokens, " . count($used) . " classes in previews\n";
foreach ($warnings as $w) echo "  warning: {$w}\n";
foreach ($errors as $e) echo "  ERROR:   {$e}\n";
echo $errors ? "FAILED\n" : "OK\n";
exit($errors ? 1 : 0);
