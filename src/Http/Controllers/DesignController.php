<?php
declare(strict_types=1);

namespace App\Http\Controllers;

/**
 * Design system: design/design-system.html is a static, versioned file (readable by AI tools in the repo)
 * that renders with the live /assets/css/site.css.
 */
final class DesignController extends AdminController
{
    public const SECTION = 'design';
    private const FILE = BASE_PATH . '/design/design-system.html';

    public function index(): void
    {
        $this->render('design/index', ['title' => 'Design', 'updated' => filemtime(self::FILE)]);
    }

    /** The page as-is, linking the live stylesheet (used by the iframe and "Open full page"). */
    public function raw(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo \App\Core\Icons::expand((string) file_get_contents(self::FILE));
    }

    /** Self-contained single file: stylesheet and brand images inlined, for sharing outside the CMS. */
    public function download(): void
    {
        $html = \App\Core\Icons::expand((string) file_get_contents(self::FILE));
        $public = BASE_PATH . '/public';

        $css = (string) file_get_contents("{$public}/assets/css/site.css");
        $html = str_replace('<link rel="stylesheet" href="/assets/css/site.css">', "<style>\n{$css}\n</style>", $html);

        $html = preg_replace_callback('#(src|href)="(/assets/(?:brand|img)/[\w.-]+\.(png|jpg|svg))"#', static function ($m) use ($public) {
            $file = $public . $m[2];
            if (!is_file($file)) {
                return $m[0];
            }
            $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml'][$m[3]];
            return $m[1] . '="data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file)) . '"';
        }, $html) ?? $html;

        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="incrementum-design-system.html"');
        echo $html;
    }
}
