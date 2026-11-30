<?php

namespace App\Marketing;

use App\Models\MarketingSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The one place the website reads its branding, contact details and wording from. Values live in marketing_settings
 * (edited under Website in the platform panel); anything missing falls back to Defaults, so the site always renders.
 */
class Site
{
    private const CACHE_KEY = 'marketing.settings';

    public const GLYPHS = ['hex' => 'Hexagon', 'spark' => 'Spark', 'layers' => 'Layers', 'cross' => 'Cross', 'orbit' => 'Orbit'];

    /** @return array<string, string> */
    public static function all(): array
    {
        $stored = [];
        try {
            $stored = Cache::remember(self::CACHE_KEY, 300, fn () => Schema::hasTable('marketing_settings') ? MarketingSetting::query()->pluck('value', 'key')->all() : []);
        } catch (Throwable) {
        }

        return array_merge(Defaults::settings(), array_filter($stored, fn ($v) => $v !== null));
    }

    public static function get(string $key, string $default = ''): string
    {
        return trim((string) (self::all()[$key] ?? $default));
    }

    /** @param array<string, string|null> $values */
    public static function save(array $values): void
    {
        foreach ($values as $key => $value) {
            MarketingSetting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
        self::flush();
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function name(): string
    {
        return self::get('brand.name') ?: 'YOUR BRAND';
    }

    public static function tagline(): string
    {
        return self::get('brand.tagline');
    }

    public static function color(): string
    {
        return self::hex(self::get('brand.color'), '#4f46e5');
    }

    public static function accent(): string
    {
        return self::hex(self::get('brand.accent'), '#06b6d4');
    }

    public static function glyph(): string
    {
        $g = self::get('brand.glyph');

        return isset(self::GLYPHS[$g]) ? $g : 'hex';
    }

    private static function hex(string $v, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $fallback;
    }

    /** The address of the favicon: an uploaded image when one is chosen, otherwise the generated icon. */
    public static function iconUrl(): string
    {
        return self::mediaUrl('brand.favicon_media') ?? route('marketing.icon');
    }

    /** The address of the logo mark: an uploaded image when one is chosen, otherwise the generated icon. */
    public static function logoUrl(): string
    {
        return self::mediaUrl('brand.logo_media') ?? route('marketing.icon');
    }

    private static function mediaUrl(string $key): ?string
    {
        $id = (int) self::get($key);
        $media = $id > 0 ? \App\Models\MarketingMedia::query()->find($id) : null;

        return $media && $media->exists() ? $media->url() : null;
    }

    /** Social links that have been filled in: label => url. @return array<string, string> */
    public static function social(): array
    {
        $out = [];
        foreach (['linkedin' => 'LinkedIn', 'x' => 'X', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube'] as $k => $label) {
            $v = self::get('social.'.$k);
            if (preg_match('#^https://#i', $v)) {
                $out[$label] = $v;
            }
        }

        return $out;
    }

    /** The inner SVG shapes of the logo glyph, drawn on a 32x32 canvas in white. */
    public static function glyphPaths(?string $glyph = null): string
    {
        return match ($glyph ?? self::glyph()) {
            'spark' => '<path d="M16 6l2.6 7.4L26 16l-7.4 2.6L16 26l-2.6-7.4L6 16l7.4-2.6z" fill="#fff"/>',
            'layers' => '<path d="M16 7l9 5-9 5-9-5z" fill="#fff"/><path d="M7 16.5l9 5 9-5M7 21l9 5 9-5" fill="none" stroke="#fff" stroke-width="2.2" stroke-linejoin="round"/>',
            'cross' => '<path d="M16 8v16M8 16h16" stroke="#fff" stroke-width="3.6" stroke-linecap="round"/>',
            'orbit' => '<circle cx="16" cy="16" r="3.6" fill="#fff"/><ellipse cx="16" cy="16" rx="9" ry="4.2" fill="none" stroke="#fff" stroke-width="2" transform="rotate(-30 16 16)"/>',
            default => '<path d="M16 6.5l8.2 4.75v9.5L16 25.5l-8.2-4.75v-9.5z" fill="none" stroke="#fff" stroke-width="2.6" stroke-linejoin="round"/><circle cx="16" cy="16" r="2.8" fill="#fff"/>',
        };
    }

    /** The logo icon as an SVG document (also the favicon). */
    public static function logoSvg(): string
    {
        $c = self::color();
        $a = self::accent();

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$c.'"/><stop offset="1" stop-color="'.$a.'"/></linearGradient></defs><rect width="32" height="32" rx="9" fill="url(#g)"/>'.self::glyphPaths().'</svg>';
    }

    /** @return array<string, string> */
    public static function contact(): array
    {
        $out = [];
        foreach (['email' => 'Email', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'address' => 'Address', 'hours' => 'Hours'] as $k => $label) {
            $v = self::get('contact.'.$k);
            if ($v !== '') {
                $out[$label] = $v;
            }
        }

        return $out;
    }

    /** A wa.me link for the configured WhatsApp number, or null. */
    public static function whatsappUrl(?string $text = null): ?string
    {
        $digits = preg_replace('/\D/', '', self::get('contact.whatsapp'));
        if (strlen((string) $digits) < 8) {
            return null;
        }

        return 'https://wa.me/'.$digits.($text ? '?text='.rawurlencode($text) : '');
    }
}
