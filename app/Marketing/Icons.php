<?php

namespace App\Marketing;

use Illuminate\Support\HtmlString;

/** Inline SVG icons from public/img/icons (Lucide, ISC licence). The icon takes the text colour of its parent. */
class Icons
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function svg(string $name, int $size = 22): HtmlString
    {
        $name = preg_replace('/[^a-z0-9-]/', '', strtolower($name)) ?: 'check';
        $raw = self::$cache[$name] ??= (function () use ($name) {
            $file = public_path('img/icons/'.$name.'.svg');

            return is_file($file) ? (string) preg_replace(['/<!--.*?-->/s', '/\s(?:width|height|class)="[^"]*"/'], '', (string) file_get_contents($file)) : '';
        })();

        return new HtmlString(str_replace('<svg', '<svg class="ic" aria-hidden="true" focusable="false" width="'.$size.'" height="'.$size.'"', $raw));
    }
}
