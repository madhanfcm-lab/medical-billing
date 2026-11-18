<?php

namespace App\Support;

/**
 * Colour maths in OKLCH, so one chosen colour can be turned into a balanced set of shades (lighter, darker, tinted) that look
 * evenly spaced to the eye, and so contrast can be checked against WCAG. Colours are handled as #RRGGBB for the browser.
 */
final class Color
{
    public function __construct(public float $l, public float $c, public float $h) {}

    public static function fromHex(string $hex): self
    {
        [$r, $g, $b] = array_map(fn ($v) => self::toLinear($v / 255), self::rgb($hex));
        $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
        $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
        $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;
        [$l, $m, $s] = [$l ** (1 / 3), $m ** (1 / 3), $s ** (1 / 3)];
        $L = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;
        $C = sqrt($a * $a + $bb * $bb);

        return new self($L, $C, $C < 1e-4 ? 0.0 : fmod(rad2deg(atan2($bb, $a)) + 360, 360));
    }

    /** A copy with the given lightness / chroma / hue (null keeps the current one). */
    public function with(?float $l = null, ?float $c = null, ?float $h = null): self
    {
        return new self($l ?? $this->l, $c ?? $this->c, $h ?? $this->h);
    }

    /** Lightness moved by $dl (0–1 scale), chroma multiplied by $cScale. */
    public function shift(float $dl, float $cScale = 1.0): self
    {
        return new self(max(0, min(1, $this->l + $dl)), $this->c * $cScale, $this->h);
    }

    /** #RRGGBB, reducing chroma until the colour fits the screen's gamut. */
    public function hex(): string
    {
        $c = $this->c;
        for ($i = 0; $i < 40; $i++) {
            [$r, $g, $b, $ok] = $this->linear($c);
            if ($ok) {
                break;
            }
            $c *= 0.93;
        }
        [$r, $g, $b] = $this->linear($c);

        return sprintf('#%02X%02X%02X', ...array_map(fn ($v) => (int) round(max(0, min(1, self::fromLinear($v))) * 255), [$r, $g, $b]));
    }

    /** WCAG contrast ratio between two #RRGGBB colours (1–21). */
    public static function contrast(string $a, string $b): float
    {
        [$la, $lb] = [self::luminance($a), self::luminance($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** Black-ish or white-ish text, whichever reads better on this colour. */
    public static function readableOn(string $hex, string $dark = '#0B1220', string $light = '#FFFFFF'): string
    {
        return self::contrast($hex, $light) >= self::contrast($hex, $dark) ? $light : $dark;
    }

    /** The colour moved lighter or darker (same hue) until it reaches the contrast against $against, or as far as it can. */
    public static function ensureContrast(string $hex, string $against, float $min = 4.5): string
    {
        if (self::contrast($hex, $against) >= $min) {
            return strtoupper($hex);
        }
        $c = self::fromHex($hex);
        $darker = self::luminance($against) > 0.4;   // on a light background, make the text darker
        for ($i = 0; $i < 100; $i++) {
            $c = $c->shift($darker ? -0.01 : 0.01);
            if (self::contrast($c->hex(), $against) >= $min) {
                break;
            }
        }

        return $c->hex();
    }

    public static function valid(?string $hex): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $hex);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(fn ($v) => self::toLinear($v / 255), self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** @return array{0: float, 1: float, 2: float, 3: bool} */
    private function linear(float $c): array
    {
        $a = $c * cos(deg2rad($this->h));
        $b = $c * sin(deg2rad($this->h));
        $l = ($this->l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($this->l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($this->l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $r = 4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s;
        $g = -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s;
        $bl = -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s;
        $ok = $r >= -0.0005 && $r <= 1.0005 && $g >= -0.0005 && $g <= 1.0005 && $bl >= -0.0005 && $bl <= 1.0005;

        return [$r, $g, $bl, $ok];
    }

    private static function toLinear(float $v): float
    {
        return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }

    private static function fromLinear(float $v): float
    {
        $v = max(0, min(1, $v));

        return $v <= 0.0031308 ? $v * 12.92 : 1.055 * ($v ** (1 / 2.4)) - 0.055;
    }
}
