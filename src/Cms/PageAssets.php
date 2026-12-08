<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Per-page CSS/JS from the code editor.
 *  - CSS is scoped to the page: every selector is prefixed with [data-page="ID"] (set on <main>), so it can't
 *    change the header, footer or other pages. html/body/:root selectors become the page scope itself.
 *    @keyframes / @font-face / @property / @counter-style stay global; @import is removed (load nothing external).
 *  - Both are written once to /cache/pages/{id}-{hash}.{css|js} (cacheable, deferred JS) and rebuilt when changed.
 */
final class PageAssets
{
    private const DIR = '/cache/pages';
    private const GLOBAL_AT = ['keyframes', '-webkit-keyframes', 'font-face', 'property', 'counter-style'];
    private const NESTED_AT = ['media', 'supports', 'container', 'layer', 'scope', 'document'];

    public static function scope(int $id): string
    {
        return '[data-page="' . $id . '"]';
    }

    /** @return array{css: ?string, js: ?string} public URLs, null when empty */
    public static function urls(int $id, string $css, string $js): array
    {
        return [
            'css' => trim($css) === '' ? null : self::file($id, 'css', self::scopeCss($css, self::scope($id))),
            'js'  => trim($js) === '' ? null : self::file($id, 'js', $js),
        ];
    }

    /** Remove cached files of a page (after save or delete). */
    public static function purge(int $id): void
    {
        foreach (glob(BASE_PATH . '/public' . self::DIR . "/{$id}-*.{css,js}", GLOB_BRACE) ?: [] as $f) {
            @unlink($f);
        }
    }

    private static function file(int $id, string $ext, string $code): string
    {
        $name = $id . '-' . substr(hash('sha256', $code), 0, 12) . '.' . $ext;
        $dir = BASE_PATH . '/public' . self::DIR;
        $path = "{$dir}/{$name}";
        if (!is_file($path)) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            foreach (glob("{$dir}/{$id}-*.{$ext}") ?: [] as $old) {
                @unlink($old);
            }
            $header = $ext === 'css' ? "/* page {$id}, scoped to " . self::scope($id) . " */\n" : "/* page {$id} */\n";
            file_put_contents("{$path}.tmp", $header . $code, LOCK_EX);
            rename("{$path}.tmp", $path);
        }
        return self::DIR . '/' . $name;
    }

    // ------------------------------------------------------------------ CSS scoping

    public static function scopeCss(string $css, string $scope): string
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css); // comments out first
        return trim(self::scopeBlock($css, $scope));
    }

    private static function scopeBlock(string $css, string $scope): string
    {
        $out = '';
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            // Prelude: up to "{" or ";" at depth 0 (outside strings).
            $start = $i;
            $quote = null;
            while ($i < $len) {
                $c = $css[$i];
                if ($quote) {
                    if ($c === '\\') { $i += 2; continue; }
                    if ($c === $quote) { $quote = null; }
                } elseif ($c === '"' || $c === "'") {
                    $quote = $c;
                } elseif ($c === '{' || $c === ';') {
                    break;
                }
                $i++;
            }
            $prelude = trim(substr($css, $start, $i - $start));
            if ($i >= $len) {
                break; // trailing junk without a block
            }
            if ($css[$i] === ';') { // statement at-rule (@import, @charset, @layer a, b;)
                $i++;
                if ($prelude !== '' && !preg_match('/^@(import|charset)\b/i', $prelude)) {
                    $out .= $prelude . ";\n";
                }
                continue;
            }
            // Block body with brace matching.
            $depth = 0;
            $bodyStart = $i + 1;
            $quote = null;
            for (; $i < $len; $i++) {
                $c = $css[$i];
                if ($quote) {
                    if ($c === '\\') { $i++; continue; }
                    if ($c === $quote) { $quote = null; }
                    continue;
                }
                if ($c === '"' || $c === "'") { $quote = $c; }
                elseif ($c === '{') { $depth++; }
                elseif ($c === '}' && --$depth === 0) { break; }
            }
            $body = substr($css, $bodyStart, $i - $bodyStart);
            $i++;

            if (preg_match('/^@([\w-]+)/', $prelude, $m)) {
                $name = strtolower($m[1]);
                if (in_array($name, self::GLOBAL_AT, true)) {
                    $out .= "{$prelude} {{$body}}\n";
                } elseif (in_array($name, self::NESTED_AT, true)) {
                    $out .= "{$prelude} {\n" . self::scopeBlock($body, $scope) . "}\n";
                } // other at-rules (@page, @namespace…) are dropped: they can't be scoped
                continue;
            }
            if ($prelude === '') {
                continue;
            }
            $out .= self::prefixSelectors($prelude, $scope) . ' {' . $body . "}\n";
        }
        return $out;
    }

    private static function prefixSelectors(string $selectors, string $scope): string
    {
        $parts = [];
        $depth = 0;
        $buf = '';
        foreach (str_split($selectors) as $c) {
            if ($c === '(' || $c === '[') { $depth++; }
            if ($c === ')' || $c === ']') { $depth--; }
            if ($c === ',' && $depth === 0) { $parts[] = $buf; $buf = ''; continue; }
            $buf .= $c;
        }
        $parts[] = $buf;
        $scoped = [];
        foreach ($parts as $sel) {
            $sel = trim($sel);
            if ($sel === '') {
                continue;
            }
            // html, body and :root mean "this page" here.
            $rest = preg_replace('/^(?:html\s*)?(?:body|:root|html)(?![\w-])/i', '', $sel, 1, $n);
            $scoped[] = $n ? trim($scope . $rest) : "{$scope} {$sel}";
        }
        return implode(', ', $scoped);
    }
}
