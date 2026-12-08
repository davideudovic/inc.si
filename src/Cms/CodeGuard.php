<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Basic protection against classic malicious input, used by the API (and media uploads):
 *  - input(): rejects injection payloads in text fields (SQL string escapes, server-side code, template/JNDI injection, NUL bytes).
 *    All database access uses prepared statements, so these would be harmless there; they are refused because no
 *    legitimate article, e-mail or alt text contains them, and they show someone is probing.
 *  - css(): removes CSS that can run code, load foreign stylesheets or break out of the <style> element.
 *  - jsFlags(): lists what a person should look at before approving page JavaScript (redirects, cookies, eval, foreign requests).
 *  - file(): refuses PDFs with active content (JavaScript, launch actions, embedded files) and images that carry code.
 */
final class CodeGuard
{
    /** pattern => what it is (shown in the error) */
    private const INJECTION = [
        '/\'\s*(or|and)\s+[\'"]?\w+[\'"]?\s*=\s*[\'"]?\w+/i' => 'SQL condition after a quote',
        '/\bunion\s+(all\s+)?select\b/i' => 'SQL UNION SELECT',
        '/;\s*(drop|truncate|alter|delete|insert|update|create)\s+(table|database|from|into|user)\b/i' => 'stacked SQL statement',
        '/\'\s*;\s*--|\'\s*--\s|\'\s*#/' => 'SQL comment after a quote',
        '/\b(sleep|benchmark|pg_sleep)\s*\(\s*\d+/i' => 'SQL timing function',
        '/\b(xp_cmdshell|information_schema|load_file\s*\(|into\s+(out|dump)file)\b/i' => 'SQL server command',
        '/<\?(php|=)?\s/i' => 'PHP code',
        '/<%[=@]?\s/' => 'server-side script tag',
        '/<!--\s*#\s*(exec|include|echo)\b/i' => 'server-side include',
        '/\$\{\s*jndi\s*:/i' => 'JNDI lookup',
        '/\{\{\s*(config|self|request|lipsum|cycler)\b|\{%\s*(import|include)\b/i' => 'template injection',
        '/\x00/' => 'NUL byte',
    ];

    /** @return string|null what was found, or null when the text is fine */
    public static function input(string $text): ?string
    {
        foreach (self::INJECTION as $re => $what) {
            if (preg_match($re, $text)) {
                return $what;
            }
        }
        return null;
    }

    /** First problem in a set of named fields, as "field: what", or null. */
    public static function fields(array $fields): ?string
    {
        foreach ($fields as $name => $value) {
            if (is_string($value) && ($hit = self::input($value)) !== null) {
                return "{$name}: {$hit}";
            }
        }
        return null;
    }

    /** @return array{0: string, 1: list<string>} [clean css, what was removed] */
    public static function css(string $css): array
    {
        $removed = [];
        $rules = [
            '~</\s*style~i' => '</style> (breaking out of the style element)',
            '~<\s*/?\s*(script|iframe|object|embed|link|meta)\b[^>]*>~i' => 'HTML tags',
            '~@import\b[^;]*;?~i' => '@import (loading other stylesheets)',
            '~expression\s*\(~i' => 'expression() (old IE script)',
            '~(java|vb)script\s*:~i' => 'javascript: URLs',
            '~-moz-binding\s*:[^;}]*~i' => '-moz-binding',
            '~behavior\s*:[^;}]*~i' => 'behavior:',
            '~url\(\s*+(?![\'"]?\s*(/(?!/)|data:image/(png|jpe?g|gif|webp|avif);|https://(www\.)?inc\.si/|#))[^)]*\)~i' => 'url() to other sites (use images from the media library)',
        ];
        foreach ($rules as $re => $what) {
            $n = 0;
            $out = preg_replace($re, '/* removed */', $css, -1, $n);
            if ($out === null) {
                return ['', ['all CSS (it could not be checked)']]; // fail closed
            }
            $css = $out;
            if ($n) {
                $removed[] = $what;
            }
        }
        return [$css, $removed];
    }

    /** Things in page JavaScript a reviewer should check. @return list<string> */
    public static function jsFlags(string $js): array
    {
        $checks = [
            '/\b(window\.|document\.|top\.|self\.)?location(\.href)?\s*=|location\.(replace|assign)\s*\(|window\.open\s*\(/i' => 'Redirects the visitor or opens another page',
            '/document\.cookie|localStorage|sessionStorage|indexedDB/i' => 'Reads or writes cookies / browser storage',
            '/\beval\s*\(|new\s+Function\s*\(|set(Timeout|Interval)\s*\(\s*[\'"`]/i' => 'Runs code from text (eval, new Function)',
            '/fetch\s*\(|XMLHttpRequest|navigator\.sendBeacon|new\s+WebSocket|\.src\s*=\s*[\'"`]https?:/i' => 'Sends requests (check where to)',
            '/document\.write|innerHTML\s*=|outerHTML\s*=|insertAdjacentHTML/i' => 'Writes HTML into the page',
            '/createElement\s*\(\s*[\'"]script|import\s*\(|importScripts/i' => 'Loads other scripts',
            '/<input|type\s*=\s*[\'"]password|addEventListener\s*\(\s*[\'"](keydown|keypress|keyup|input)[\'"]/i' => 'Creates fields or listens to typing',
            '/atob\s*\(|\\\\x[0-9a-f]{2}|\\\\u00[0-9a-f]{2}|String\.fromCharCode/i' => 'Hidden (encoded) text or code',
            '/https?:\/\/(?!(www\.)?inc\.si\b)[a-z0-9.-]+/i' => 'Mentions other sites',
        ];
        $out = [];
        foreach ($checks as $re => $what) {
            if (preg_match($re, $js)) {
                $out[] = $what;
            }
        }
        if (($hit = self::input($js)) !== null) {
            $out[] = "Looks like an injection payload ({$hit})";
        }
        return $out;
    }

    /** Uploaded file check by type. @return string|null why it is refused */
    public static function file(string $path, string $mime): ?string
    {
        $data = (string) file_get_contents($path);
        if ($mime === 'application/pdf') {
            // Active content in a PDF: scripts, actions that start programs or open links on opening, embedded files, forms with scripts.
            if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData)\b#', $data, $m)) {
                return "The PDF contains active content (/{$m[1]}). Export it again as a plain PDF (e.g. \"PDF/A\" or print to PDF).";
            }
            if (preg_match('#/OpenAction\b[^>]*/URI\b#s', $data)) {
                return 'The PDF opens a web address by itself (/OpenAction /URI). Export it again without actions.';
            }
            return null;
        }
        // Only unambiguous markers: short ones such as "<%" or "<?=" occur by chance in compressed image data.
        if (str_starts_with($mime, 'image/') && preg_match('/<\?php\b|<\?=\s*\$|<script\b[^>]{0,40}>|\beval\s*\(\s*(base64_decode|gzinflate|str_rot13|\$_(GET|POST|REQUEST|COOKIE))|\b(system|passthru|shell_exec)\s*\(\s*\$_/i', $data, $m)) {
            return 'The image contains code (' . trim($m[0]) . '). Save it again from an image editor.';
        }
        return null;
    }
}
