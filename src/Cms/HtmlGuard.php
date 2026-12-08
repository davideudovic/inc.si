<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Executable or hijacking code in HTML saved by non-administrators (editors) and AI assistants (API):
 *  - <script>, <object>, <embed>, <applet>, <base>, <link>, every <meta> (refresh redirects), SVG animation of links;
 *  - event attributes (onclick=…), javascript:/vbscript:/data: URLs in links, scripts in style="" (expression(), url(javascript:));
 *  - <iframe> except embeds from YouTube and Vimeo (and never srcdoc);
 *  - <form> that posts anywhere else than the site's own /obrazec (phishing forms), formaction on buttons.
 * Page JavaScript belongs in the JS tab, which only administrators may change (from the API it waits for approval).
 * Clean HTML is returned unchanged (byte for byte); only HTML that contains such code is re-serialised.
 */
final class HtmlGuard
{
    private const BAD_TAGS = ['script', 'object', 'embed', 'base', 'applet', 'link', 'meta', 'frame', 'frameset', 'animate', 'set', 'portal'];
    private const URL_ATTRS = ['href', 'src', 'action', 'formaction', 'xlink:href', 'data', 'poster', 'background', 'ping', 'srcset'];
    private const IFRAME_HOSTS = ['www.youtube-nocookie.com', 'www.youtube.com', 'youtube.com', 'player.vimeo.com'];

    /** @return array{0: string, 1: list<string>} [html, human-readable list of what was removed] */
    public static function clean(string $html): array
    {
        if (!preg_match('/<\s*(script|object|embed|base|applet|iframe|meta|link|form|frame|frameset|animate|set|portal)\b|\son[a-z]+\s*=|\sformaction\s*=|javascript\s*:|vbscript\s*:|data\s*:|expression\s*\(/i', $html)) {
            return [$html, []];
        }
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        $removed = [];
        foreach (iterator_to_array($doc->body->querySelectorAll('*')) as $el) {
            $tag = strtolower($el->localName);
            if (in_array($tag, self::BAD_TAGS, true)
                || ($tag === 'iframe' && ($el->hasAttribute('srcdoc') || !self::allowedFrame((string) $el->getAttribute('src'))))) {
                $removed[] = "<{$tag}>";
                $el->remove();
                continue;
            }
            if ($tag === 'form' && !self::ownFormAction((string) ($el->getAttribute('action') ?? ''))) {
                $removed[] = '<form> posting to another site';
                $el->remove();
                continue;
            }
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->name);
                $value = preg_replace('/[\s\x00-\x1f]+/', '', strtolower($attr->value)) ?? '';
                $badUrl = in_array($name, self::URL_ATTRS, true)
                    && (preg_match('/(^|,)(javascript|vbscript):/', $value)
                        || (str_starts_with($value, 'data:') && !($name === 'src' && $tag === 'img' && preg_match('#^data:image/(png|jpe?g|gif|webp|avif);#', $value))));
                if (str_starts_with($name, 'on') || $name === 'formaction' || $badUrl
                    || ($name === 'style' && preg_match('/expression\(|javascript:|vbscript:|-moz-binding|behavior:|url\((?![\'"]?(\/|#|https:\/\/(www\.)?inc\.si\/))/', $value))) {
                    $removed[] = "{$name}=\"…\" on <{$tag}>";
                    $el->removeAttribute($attr->name);
                }
            }
        }
        return $removed ? [$doc->body->innerHTML, array_values(array_unique($removed))] : [$html, []];
    }

    private static function allowedFrame(string $src): bool
    {
        $u = parse_url(trim($src));
        return ($u['scheme'] ?? '') === 'https' && in_array(strtolower($u['host'] ?? ''), self::IFRAME_HOSTS, true);
    }

    /** Forms may only post to the site's own form handler (or have no action). */
    private static function ownFormAction(string $action): bool
    {
        $a = trim($action);
        return $a === '' || $a === '/obrazec' || (bool) preg_match('#^https://(www\.)?inc\.si/obrazec$#i', $a);
    }
}
