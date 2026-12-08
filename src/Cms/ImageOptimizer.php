<?php
declare(strict_types=1);

namespace App\Cms;

use App\Core\Settings;

/**
 * Web-ready images (Settings → Media): JPG/PNG become WebP, anything wider than the maximum is scaled down.
 * Runs on every upload (MediaLibrary::store) and in bulk for older files (bin/optimize-images.php).
 * GIF (may be animated) and AVIF are left as they are. Imagick when available, GD otherwise.
 */
final class ImageOptimizer
{
    private const MAX_HEIGHT_FACTOR = 2; // tall images (infographics) may be up to 2x the max width in height

    public static function enabled(): bool
    {
        return Settings::get('image_optimize') !== '0';
    }

    public static function maxWidth(): int
    {
        return max(400, min(4000, (int) (Settings::get('image_max_width') ?: 1600)));
    }

    public static function quality(): int
    {
        return max(50, min(95, (int) (Settings::get('image_quality') ?: 82)));
    }

    /** Does this file need work? */
    public static function needs(string $mime, ?int $width): bool
    {
        if (!self::enabled() || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return false;
        }
        return $mime !== 'image/webp' || ($width ?? 0) > self::maxWidth();
    }

    /** Smaller WebP copy of $src, $width pixels wide (responsive variants, see ResponsiveImages). */
    public static function resizeToWebp(string $src, string $dest, int $width): bool
    {
        try {
            if (class_exists(\Imagick::class)) {
                $im = new \Imagick($src);
                $im = $im->coalesceImages()->getImage();
                $im->autoOrient();
                $im->thumbnailImage($width, 0);
                $im->stripImage();
                $im->setImageFormat('webp');
                $im->setImageCompressionQuality(self::quality());
                $im->setOption('webp:method', '6');
                $ok = $im->writeImage($dest . '.tmp');
                $im->clear();
            } else {
                $img = imagecreatefromstring((string) file_get_contents($src));
                if (!$img) {
                    return false;
                }
                $h = max(1, (int) round(imagesy($img) * $width / imagesx($img)));
                $dst = imagecreatetruecolor($width, $h);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $img, 0, 0, 0, 0, $width, $h, imagesx($img), imagesy($img));
                $ok = imagewebp($dst, $dest . '.tmp', self::quality());
            }
            return $ok && rename($dest . '.tmp', $dest);
        } catch (\Throwable) {
            @unlink($dest . '.tmp');
            return false;
        }
    }

    /**
     * Write an optimized WebP of $src to $dest.
     * @return array{0: bool, 1: int, 2: int, 3: string} [ok, width, height, error]
     */
    public static function toWebp(string $src, string $dest): array
    {
        try {
            $maxW = self::maxWidth();
            $maxH = $maxW * self::MAX_HEIGHT_FACTOR;
            if (class_exists(\Imagick::class)) {
                $im = new \Imagick($src);
                $im = $im->coalesceImages()->getImage(); // first frame only
                $im->autoOrient();                      // respect camera rotation before EXIF is stripped
                if ($im->getImageWidth() > $maxW || $im->getImageHeight() > $maxH) {
                    $im->thumbnailImage($maxW, $maxH, true);
                }
                $im->stripImage();
                $im->setImageFormat('webp');
                $im->setImageCompressionQuality(self::quality());
                $im->setOption('webp:method', '6');
                $ok = $im->writeImage($dest);
                [$w, $h] = [$im->getImageWidth(), $im->getImageHeight()];
                $im->clear();
                return [$ok, $w, $h, $ok ? '' : 'write failed'];
            }
            $img = imagecreatefromstring((string) file_get_contents($src));
            if (!$img) {
                return [false, 0, 0, 'unreadable image'];
            }
            [$w, $h] = [imagesx($img), imagesy($img)];
            $scale = min(1, $maxW / $w, $maxH / $h);
            if ($scale < 1) {
                $nw = (int) round($w * $scale);
                $nh = (int) round($h * $scale);
                $dst = imagecreatetruecolor($nw, $nh);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                $img = $dst;
                [$w, $h] = [$nw, $nh];
            }
            imagepalettetotruecolor($img);
            imagesavealpha($img, true);
            $ok = imagewebp($img, $dest, self::quality());
            return [$ok, $w, $h, $ok ? '' : 'write failed'];
        } catch (\Throwable $e) {
            return [false, 0, 0, $e->getMessage()];
        }
    }
}
