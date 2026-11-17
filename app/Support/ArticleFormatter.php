<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Turns an article typed as plain text into safe HTML. A blank line starts a new paragraph, a line starting with "## " is a
 * heading, "- " lines are a list, and **bold** works. Everything else is escaped, so nothing can be injected.
 */
class ArticleFormatter
{
    public static function html(?string $text): string
    {
        $out = [];
        $list = [];
        $flush = function () use (&$out, &$list) {
            if ($list) {
                $out[] = '<ul>'.implode('', array_map(fn ($li) => '<li>'.self::inline($li).'</li>', $list)).'</ul>';
                $list = [];
            }
        };

        foreach (preg_split('/\R/', trim((string) $text)) as $line) {
            $line = rtrim($line);
            if (str_starts_with($line, '- ')) {
                $list[] = substr($line, 2);

                continue;
            }
            $flush();
            if ($line === '') {
                continue;
            }
            $out[] = str_starts_with($line, '## ') ? '<h2 id="'.(Str::slug(trim(substr($line, 3))) ?: 'section').'">'.self::inline(substr($line, 3)).'</h2>' : (str_starts_with($line, '### ') ? '<h3>'.self::inline(substr($line, 4)).'</h3>' : '<p>'.self::inline($line).'</p>');
        }
        $flush();

        return implode("\n", $out);
    }

    /** The "## " headings of an article, keyed by the anchor each one gets, for a table of contents. @return array<string, string> */
    public static function headings(?string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim((string) $text)) as $line) {
            if (str_starts_with(rtrim($line), '## ')) {
                $title = trim(substr(rtrim($line), 3));
                $out[Str::slug($title) ?: 'section-'.(count($out) + 1)] = $title;
            }
        }

        return $out;
    }

    private static function inline(string $text): string
    {
        return preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', e($text));
    }
}
