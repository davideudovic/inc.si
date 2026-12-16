<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Database;

/**
 * Responsive images for the public site.
 *
 * Variants: every raster image in the media library gets smaller WebP copies at /uploads/sizes/<width>/<same path>.webp
 * (only widths smaller than the image). They are made on upload (MediaLibrary::store), for older files by
 * `php bin/image-variants.php`, and after every deploy (bin/deploy-pull.sh). They are never made during a page request.
 *
 * filter(): runs over every rendered public page. Each <img> from /uploads/ without its own srcset gets
 *  - srcset with the variants that exist, plus the image itself at its real width;
 *  - sizes for the component it sits in (post card, avatar, logo, hero ... see SIZES);
 *  - width/height that match the image's real proportions (Lighthouse "aspect ratio"; also prevents layout shift).
 * Only the <img> tags change; the rest of the page stays byte for byte the same.
 */
final class ResponsiveImages
{
    public const WIDTHS = [160, 320, 480, 640, 960, 1280];
    private const DIR = '/uploads/sizes';

    /** Closest matching class (on the image or an ancestor) => sizes. Order matters: first match wins per element. */
    private const SIZES = [
        'section-photo' => '100vw',
        'site-logo' => '52px',
        'footer-logo' => '64px',
        'author-avatar--lg' => '128px',
        'author-avatar' => '64px',
        'testimonials' => '48px',
        'search-result-image' => '(max-width: 640px) 96px, 200px',
        'post-card' => '(max-width: 700px) calc(100vw - 32px), (max-width: 1100px) 50vw, 380px',
        'member' => '(max-width: 700px) calc(100vw - 32px), 380px',
        'gallery' => '(max-width: 700px) 50vw, 380px',
        'video-grid' => '(max-width: 560px) calc(100vw - 32px), 300px',
        'card-media' => '(max-width: 900px) calc(100vw - 32px), 560px',
        'hero--split' => '(max-width: 900px) calc(100vw - 32px), 560px',
        'hero-media' => '(max-width: 900px) calc(100vw - 32px), 560px',
        'video-embed' => '(max-width: 900px) calc(100vw - 32px), 680px',
        'article-hero' => '(max-width: 800px) calc(100vw - 32px), 760px',
    ];
    private const DEFAULT_SIZES = '(max-width: 800px) calc(100vw - 32px), 700px';

    // ------------------------------------------------------------------ variants

    public static function variantPath(string $path, int $width): string
    {
        return self::DIR . '/' . $width . preg_replace('~^/uploads~', '', preg_replace('/\.(jpe?g|png|webp)$/i', '', $path)) . '.webp';
    }

    private static function eligible(string $path): bool
    {
        return str_starts_with($path, '/uploads/') && !str_starts_with($path, '/uploads/originals/')
            && !str_starts_with($path, self::DIR . '/') && (bool) preg_match('/\.(jpe?g|png|webp)$/i', $path);
    }

    /** Make the missing (or outdated) variants of one image. @return int variants written */
    public static function generate(string $path, int $width): int
    {
        if (!self::eligible($path) || $width <= 0) {
            return 0;
        }
        $src = BASE_PATH . '/public' . $path;
        if (!is_file($src)) {
            return 0;
        }
        $made = 0;
        foreach (self::WIDTHS as $w) {
            if ($w >= $width * 0.9) {
                break; // the image itself is close enough
            }
            $dest = BASE_PATH . '/public' . self::variantPath($path, $w);
            if (is_file($dest) && filemtime($dest) >= filemtime($src)) {
                continue;
            }
            if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0755, true) && !is_dir(dirname($dest))) {
                continue;
            }
            if (ImageOptimizer::resizeToWebp($src, $dest, $w)) {
                $made++;
            }
        }
        return $made;
    }

    public static function deleteVariants(string $path): void
    {
        if (!self::eligible($path)) {
            return;
        }
        foreach (self::WIDTHS as $w) {
            @unlink(BASE_PATH . '/public' . self::variantPath($path, $w));
        }
    }

    // ------------------------------------------------------------------ page filter

    public static function filter(string $html): string
    {
        if (!preg_match_all('/<img\b[^>]*>/i', $html, $tags)) {
            return $html;
        }
        $paths = [];
        foreach ($tags[0] as $tag) {
            if (($src = self::attr($tag, 'src')) !== null && self::eligible($src)) {
                $paths[$src] = true;
            }
        }
        if (!$paths) {
            return $html;
        }
        $media = self::mediaSizes(array_keys($paths));
        if (!$media) {
            return $html;
        }
        $sizes = self::contextSizes($html, count($tags[0]));

        $i = -1;
        return preg_replace_callback('/<img\b[^>]*>/i', function (array $m) use (&$i, $media, $sizes): string {
            $i++;
            $tag = $m[0];
            $src = self::attr($tag, 'src');
            if ($src === null || !isset($media[$src])) {
                return $tag;
            }
            [$w, $h] = $media[$src];
            if (self::attr($tag, 'srcset') === null) {
                $set = [];
                foreach (self::WIDTHS as $vw) {
                    if ($vw >= $w * 0.9) {
                        break;
                    }
                    $vp = self::variantPath($src, $vw);
                    if (is_file(BASE_PATH . '/public' . $vp)) {
                        $set[] = "{$vp} {$vw}w";
                    }
                }
                if ($set) {
                    $set[] = "{$src} {$w}w";
                    $tag = self::setAttr($tag, 'srcset', implode(', ', $set));
                    if (self::attr($tag, 'sizes') === null) {
                        $tag = self::setAttr($tag, 'sizes', $sizes[$i] ?? self::DEFAULT_SIZES);
                    }
                }
            }
            // width/height in the real proportions (keeps the displayed width the author chose)
            $aw = (int) (self::attr($tag, 'width') ?? 0);
            if ($aw <= 0) {
                $tag = self::setAttr(self::setAttr($tag, 'width', (string) $w), 'height', (string) $h);
            } elseif (abs((int) (self::attr($tag, 'height') ?? 0) - $aw * $h / $w) > 1) {
                $tag = self::setAttr($tag, 'height', (string) max(1, (int) round($aw * $h / $w)));
            }
            return $tag;
        }, $html) ?? $html;
    }

    /** @return array<string, array{0:int,1:int}> path => [width, height] */
    private static function mediaSizes(array $paths): array
    {
        $q = Database::connection()->prepare('SELECT path, width, height FROM media WHERE width > 0 AND height > 0 AND path IN (' . implode(',', array_fill(0, count($paths), '?')) . ')');
        $q->execute($paths);
        $out = [];
        foreach ($q->fetchAll() as $r) {
            $out[$r['path']] = [(int) $r['width'], (int) $r['height']];
        }
        return $out;
    }

    /** sizes for each <img> in document order, from the component it sits in. Empty when the parse does not line up. */
    private static function contextSizes(string $html, int $expected): array
    {
        try {
            $doc = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($doc->getElementsByTagName('img') as $img) {
            $sizes = self::DEFAULT_SIZES;
            for ($el = $img; $el instanceof \Dom\Element; $el = $el->parentElement) {
                $classes = preg_split('/\s+/', (string) $el->getAttribute('class')) ?: [];
                foreach (self::SIZES as $cls => $s) {
                    if (in_array($cls, $classes, true)) {
                        $sizes = $s;
                        break 2;
                    }
                }
            }
            $out[] = $sizes;
        }
        return count($out) === $expected ? $out : [];
    }

    private static function attr(string $tag, string $name): ?string
    {
        return preg_match('/\s' . $name . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m)
            ? html_entity_decode($m[2] !== '' ? $m[2] : ($m[3] ?? '') . ($m[4] ?? ''), ENT_QUOTES | ENT_HTML5)
            : null;
    }

    private static function setAttr(string $tag, string $name, string $value): string
    {
        $v = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5);
        $re = '/(\s' . $name . '\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s>]+)/i';
        if (preg_match($re, $tag)) {
            return preg_replace($re, '${1}"' . $v . '"', $tag, 1);
        }
        return preg_replace('~\s*/?>$~', ' ' . $name . '="' . $v . '"$0', $tag, 1);
    }
}
