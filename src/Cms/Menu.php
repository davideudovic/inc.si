<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Site menu from the "Menu" template (Content → Templates → Menu), written as a plain HTML list:
 *
 *   <ul>
 *     <li><a href="/dovoljenja">Dovoljenja</a></li>
 *     <li><a href="/storitve">Storitve</a>          ← an item with a nested list becomes a dropdown
 *       <ul><li><a href="/storitve/inc">INC+</a></li></ul>
 *     </li>
 *   </ul>
 *
 * Only the structure (labels, links, nesting) is used; the site renders its own accessible markup,
 * so classes or styles written in the template have no effect.
 */
final class Menu
{
    /** @return list<array{label: string, url: string, children: list<array{label: string, url: string}>}> */
    public static function parse(string $html): array
    {
        if (trim($html) === '' || !str_contains($html, '<li')) {
            return [];
        }
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        $list = $doc->body->querySelector('ul, ol');
        return $list ? self::items($list, 0) : [];
    }

    private static function items(\Dom\Element $list, int $depth): array
    {
        $out = [];
        foreach ($list->childNodes as $li) {
            if (!$li instanceof \Dom\Element || strtolower($li->localName) !== 'li') {
                continue;
            }
            $link = null;
            $sub = null;
            foreach ($li->childNodes as $c) {
                if (!$c instanceof \Dom\Element) {
                    continue;
                }
                $tag = strtolower($c->localName);
                if ($tag === 'a' && !$link) { $link = $c; }
                if (($tag === 'ul' || $tag === 'ol') && !$sub) { $sub = $c; }
            }
            // Label: the link text, or the item's own text when it is only a dropdown heading.
            $label = trim(preg_replace('/\s+/u', ' ', $link ? $link->textContent : self::ownText($li)) ?? '');
            if ($label === '') {
                continue;
            }
            $url = $link ? trim((string) $link->getAttribute('href')) : '';
            if (preg_match('/^\s*(javascript|vbscript|data):/i', $url)) {
                $url = '';
            }
            $out[] = [
                'label' => $label,
                'url' => $url,
                'children' => $sub && $depth === 0 ? self::items($sub, 1) : [], // one dropdown level
            ];
        }
        return $out;
    }

    private static function ownText(\Dom\Element $li): string
    {
        $t = '';
        foreach ($li->childNodes as $n) {
            if ($n instanceof \Dom\Text) {
                $t .= $n->textContent;
            } elseif ($n instanceof \Dom\Element && !in_array(strtolower($n->localName), ['ul', 'ol'], true)) {
                $t .= $n->textContent;
            }
        }
        return $t;
    }
}
