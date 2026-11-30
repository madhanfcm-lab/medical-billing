<?php

namespace App\Marketing;

use Illuminate\Support\Collection;

/** Small helpers for page content that is not a table of its own. */
class Content
{
    /** Every feature across the given plans, with which plan includes it. @return list<array{feature: string, in: list<bool>}> */
    public static function featureMatrix(Collection $plans): array
    {
        $all = $plans->flatMap(fn ($p) => (array) $p->features)->unique()->values();

        return $all->map(fn ($f) => ['feature' => $f, 'in' => $plans->map(fn ($p) => in_array($f, (array) $p->features, true))->all()])->all();
    }

    /** Legal text with its simple markup ("## Heading", blank-line paragraphs) turned into safe HTML. */
    public static function legal(string $key): string
    {
        return self::legalHtml(Site::get('legal.'.$key));
    }

    public static function legalHtml(string $text): string
    {
        $html = '';
        foreach (preg_split('/\n{2,}/', trim($text)) ?: [] as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $lines = preg_split('/\n/', $block) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if (str_starts_with($line, '## ')) {
                    $html .= '<h2>'.e(substr($line, 3)).'</h2>';
                } elseif ($line !== '') {
                    $html .= '<p>'.e($line).'</p>';
                }
            }
        }

        return $html;
    }
}
