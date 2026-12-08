<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Render templates/{$name}.php, optionally wrapped in a layout that receives $content. */
    public static function render(string $name, array $data = [], ?string $layout = null): string
    {
        $content = self::capture(BASE_PATH . "/templates/{$name}.php", $data);
        if ($layout === null) {
            return $content;
        }
        return self::capture(BASE_PATH . "/templates/{$layout}.php", $data + ['content' => $content]);
    }

    private static function capture(string $file, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
