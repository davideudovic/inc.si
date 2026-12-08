<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Tabler Icons (outline, MIT) rendered as inline SVG: 1.5px stroke, currentColor, sizes 16/20/24 (design system).
 * In PHP templates:   <?= Icons::svg('phone') ?>  or  Icons::svg('phone', 20, 'Pokličite nas')
 * In content/templates edited in the admin:  {icon:phone}  or  {icon:phone 20}
 * Browse names in the admin under Media → Icons.
 */
final class Icons
{
    public const SIZES = [16, 20, 24, 32, 40, 48];
    private const STROKE = '1.5';
    private static ?array $set = null;

    public static function all(): array
    {
        return self::$set ??= require BASE_PATH . '/resources/icons/tabler/outline.php';
    }

    public static function exists(string $name): bool
    {
        return isset(self::all()[$name]);
    }

    /** Inline SVG; decorative (aria-hidden) unless $label is given. Unknown name → empty string. */
    public static function svg(string $name, int $size = 24, ?string $label = null, string $class = ''): string
    {
        $inner = self::all()[$name] ?? null;
        if ($inner === null) {
            return '';
        }
        $size = in_array($size, self::SIZES, true) ? $size : 24;
        $a11y = $label !== null && $label !== ''
            ? 'role="img" aria-label="' . View::e($label) . '"'
            : 'aria-hidden="true" focusable="false"';
        $cls = trim("icon icon-{$name} {$class}");
        return '<svg class="' . View::e($cls) . '" xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size
            . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . self::STROKE
            . '" stroke-linecap="round" stroke-linejoin="round" ' . $a11y . '>' . $inner . '</svg>';
    }

    /** Replace {icon:name} / {icon:name 20} placeholders in HTML; unknown names are left visible so editors notice. */
    public static function expand(string $html): string
    {
        if (!str_contains($html, '{icon:')) {
            return $html;
        }
        return (string) preg_replace_callback(
            '/\{icon:([a-z0-9-]+)(?:\s+(\d{2}))?\}/',
            fn($m) => self::exists($m[1]) ? self::svg($m[1], (int) ($m[2] ?? 24)) : $m[0],
            $html
        );
    }
}
