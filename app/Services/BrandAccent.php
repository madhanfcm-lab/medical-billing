<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Color;

/**
 * The clinic's one brand colour. The public website, patient portal and error pages ship static Light and Dark tokens
 * (public/css/site.css); the only thing a clinic customises is this accent, held in the `brand_accent` setting (#RRGGBB).
 * For any accent this builds the handful of accent-derived tokens (hover, text, tint, ...) for both modes, keeping text
 * readable. When the accent equals the built-in default nothing is emitted, because the static tokens already match.
 */
class BrandAccent
{
    public const KEY = 'brand_accent';

    public const DEFAULT = '#C9952B';

    /** Static surfaces the accent is checked against (they are the site.css token values). */
    private const LIGHT = ['bg' => '#FFFFFF', 'alt' => '#FBF7EF', 'deep' => '#0B1B33'];

    private const DARK = ['bg' => '#0A1018', 'alt' => '#111721', 'deep' => '#04070F'];

    public static function valid(?string $hex): bool
    {
        return is_string($hex) && Color::valid($hex);
    }

    /** The accent saved for this clinic, or the default. Never throws: error pages must always render. */
    public function current(?int $organizationId = null): string
    {
        try {
            $saved = Setting::get(self::KEY, null, $organizationId);
        } catch (\Throwable) {
            return self::DEFAULT;
        }

        return self::valid($saved) ? strtoupper($saved) : self::DEFAULT;
    }

    /** CSS for the accent-derived tokens of one chosen accent; empty for the default accent. */
    public function css(?string $hex = null): string
    {
        $hex = strtoupper($hex ?? $this->current());
        if (! self::valid($hex) || $hex === self::DEFAULT) {
            return '';
        }

        return ':root,[data-theme="light"]{'.$this->vars($this->tokens($hex, 'light')).'}'.PHP_EOL
            .'[data-theme="dark"]{'.$this->vars($this->tokens($hex, 'dark')).'}'.PHP_EOL;
    }

    /**
     * @return array<string, string>
     */
    public function tokens(string $hex, string $mode): array
    {
        $a = Color::fromHex($hex);
        $s = $mode === 'dark' ? self::DARK : self::LIGHT;

        if ($mode === 'dark') {
            $accent = $a->with(max(0.76, min($a->l, 0.82)), $a->c * 0.92)->hex();
            $tint = $a->with(0.30, 0.06)->hex();
            $hover = Color::fromHex($accent)->shift(0.05)->hex();
        } else {
            $accent = $hex;
            $tint = $a->with(0.945, $a->c * 0.3)->hex();
            $hover = $a->shift(-0.06)->hex();
        }

        return [
            '--color-accent' => $accent,
            '--color-accent-hover' => $hover,
            '--color-on-accent' => Color::readableOn($accent),
            '--color-accent-text' => Color::ensureContrast($accent, $s['alt'], 4.5),
            '--color-accent-on-dark' => Color::ensureContrast($accent, $s['deep'], 4.5),
            '--color-accent-tint' => $tint,
            '--color-star' => Color::ensureContrast($accent, $s['bg'], 3.0),
        ];
    }

    /** @param  array<string, string>  $vars */
    private function vars(array $vars): string
    {
        return implode('', array_map(fn ($k, $v) => "{$k}:{$v};", array_keys($vars), $vars));
    }
}
