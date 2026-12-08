<?php
declare(strict_types=1);

namespace App\Core;

final class Slug
{
    public static function make(string $text): string
    {
        $map = ['č'=>'c','ć'=>'c','š'=>'s','ž'=>'z','đ'=>'dj','Č'=>'c','Ć'=>'c','Š'=>'s','Ž'=>'z','Đ'=>'dj','ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss'];
        $text = strtr($text, $map);
        if (function_exists('transliterator_transliterate')) {
            $text = transliterator_transliterate('Any-Latin; Latin-ASCII', $text) ?: $text;
        }
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-');
    }

    /** Normalize a URL path to "/a/b" form ("/" for root). */
    public static function path(string ...$segments): string
    {
        $parts = [];
        foreach ($segments as $s) {
            foreach (explode('/', $s) as $p) {
                if ($p !== '') {
                    $parts[] = $p;
                }
            }
        }
        return '/' . implode('/', $parts);
    }
}
