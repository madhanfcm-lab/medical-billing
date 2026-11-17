<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Color;

/**
 * The website's look. The admin chooses a few things (two base colours, a background tone, glass, shape, type, motion); this
 * turns them into every colour, shadow and radius the CSS uses as variables, for both light and dark mode. The result is
 * written into the page head by the server, so there is never a flash of the wrong colours.
 */
class ThemeService
{
    public const KEY = 'site_theme';

    public const HISTORY = 'site_theme_history';

    /** @return array<string, mixed> the saved choices merged over the defaults */
    public function settings(?int $organizationId = null): array
    {
        $saved = json_decode((string) Setting::get(self::KEY, null, $organizationId), true);

        return $this->clean(is_array($saved) ? $saved : []);
    }

    /**
     * Make any input safe: unknown values fall back to the defaults.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    public function clean(array $in): array
    {
        $d = config('theme.defaults');
        $hex = fn ($v, $fallback) => Color::valid($v) ? strtoupper($v) : $fallback;
        $zones = array_values(array_intersect(array_keys(config('theme.glass_zones')), (array) ($in['glass_zones'] ?? $d['glass_zones'])));

        return [
            'preset' => array_key_exists($in['preset'] ?? '', config('theme.presets')) ? $in['preset'] : (($in['preset'] ?? '') === 'custom' ? 'custom' : $d['preset']),
            'primary' => $hex($in['primary'] ?? null, $d['primary']), 'accent' => $hex($in['accent'] ?? null, $d['accent']),
            'tone' => array_key_exists($in['tone'] ?? '', config('theme.tones')) ? $in['tone'] : $d['tone'],
            'primary_dark' => Color::valid($in['primary_dark'] ?? null) ? strtoupper($in['primary_dark']) : null,
            'accent_dark' => Color::valid($in['accent_dark'] ?? null) ? strtoupper($in['accent_dark']) : null,
            'mode' => in_array($in['mode'] ?? '', ['system', 'light', 'dark'], true) ? $in['mode'] : $d['mode'],
            'show_toggle' => filter_var($in['show_toggle'] ?? $d['show_toggle'], FILTER_VALIDATE_BOOLEAN),
            'glass' => filter_var($in['glass'] ?? $d['glass'], FILTER_VALIDATE_BOOLEAN),
            'glass_intensity' => max(0, min(100, (int) ($in['glass_intensity'] ?? $d['glass_intensity']))),
            'glass_zones' => $zones,
            'radius' => array_key_exists($in['radius'] ?? '', config('theme.radius')) ? $in['radius'] : $d['radius'],
            'font' => array_key_exists($in['font'] ?? '', config('theme.fonts')) ? $in['font'] : $d['font'],
            'motion' => in_array($in['motion'] ?? '', ['full', 'subtle', 'off'], true) ? $in['motion'] : $d['motion'],
            'page_transitions' => filter_var($in['page_transitions'] ?? $d['page_transitions'], FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /** The saved settings, or the defaults when the database cannot be read (error pages must always render). @return array<string, mixed> */
    public function safeSettings(): array
    {
        try {
            return $this->settings();
        } catch (\Throwable) {
            return $this->clean([]);
        }
    }

    /** The attributes for the <html> tag as a string. */
    public function htmlAttributeString(?array $s = null): string
    {
        $s ??= $this->safeSettings();

        return 'data-theme="light" '.collect($this->htmlAttributes($s))->map(fn ($v, $k) => $k.'="'.e($v).'"')->implode(' ');
    }

    /** @param  array<string, mixed>|null  $s */
    public function css(?array $s = null): string
    {
        $s ??= $this->settings();
        $r = config('theme.radius.'.$s['radius']);
        $f = config('theme.fonts.'.$s['font']);
        [$dur, $spring] = match ($s['motion']) {
            'off' => ['0.01ms', 'linear'], 'subtle' => ['200ms', 'cubic-bezier(.2,.7,.2,1)'], default => ['320ms', 'cubic-bezier(.34,1.56,.64,1)'],
        };
        $t = (int) $s['glass_intensity'] / 100;   // 0 = Clear, 1 = Tinted
        $alpha = round(0.30 + 0.60 * $t, 3);
        $blur = round(26 - 12 * $t).'px';
        $sat = round(1.8 - 0.55 * $t, 2);

        $root = "--font-heading:{$f['heading']};--font-body:{$f['body']};--radius-sm:{$r['sm']};--radius-md:{$r['md']};--radius-lg:{$r['lg']};--radius-xl:{$r['xl']};"
            ."--motion-duration:{$dur};--motion-ease:cubic-bezier(.2,.7,.2,1);--motion-spring:{$spring};"
            ."--glass-alpha:{$alpha};--glass-blur:{$blur};--glass-saturate:{$sat};";

        $css = ':root{'.$root.'}'.PHP_EOL
            .':root,[data-theme="light"]{color-scheme:light;'.$this->vars($this->tokens($s, 'light')).'}'.PHP_EOL
            .'[data-theme="dark"]{color-scheme:dark;'.$this->vars($this->tokens($s, 'dark')).'}'.PHP_EOL;

        return $css.($s['page_transitions'] && $s['motion'] !== 'off' ? '@view-transition{navigation:auto}'.PHP_EOL : '');
    }

    /** @param  array<string, mixed>  $s  @return array<string, string> attributes for the <html> tag */
    public function htmlAttributes(array $s): array
    {
        return ['data-glass' => $s['glass'] ? 'on' : 'off', 'data-gz' => implode(' ', $s['glass_zones']), 'data-motion' => $s['motion'], 'data-mode' => $s['mode'], 'data-toggle' => $s['show_toggle'] ? '1' : '0'];
    }

    /** @param  array<string, mixed>  $s */
    public function fontsUrl(array $s): string
    {
        return 'https://fonts.googleapis.com/css2?'.config('theme.fonts.'.$s['font'].'.google').'&display=swap';
    }

    /**
     * Every colour token for one mode, as #RRGGBB.
     *
     * @param  array<string, mixed>  $s
     * @return array<string, string>
     */
    public function tokens(array $s, string $mode): array
    {
        $tone = config('theme.tones.'.$s['tone']);
        $p = Color::fromHex($s['primary']);
        $a = Color::fromHex($s['accent']);
        $ph = $p->c < 0.01 ? $tone['h'] : $p->h;

        if ($mode === 'dark') {
            $bg = (new Color(0.17, 0.02, $ph))->hex();
            $alt = (new Color(0.205, 0.022, $ph))->hex();
            $surface = (new Color(0.235, 0.024, $ph))->hex();
            $raised = (new Color(0.275, 0.026, $ph))->hex();
            $border = (new Color(0.34, 0.025, $ph))->hex();
            $strong = Color::ensureContrast((new Color(0.5, 0.03, $ph))->hex(), $bg, 3.0);
            $text = (new Color(0.94, 0.008, $ph))->hex();
            $heading = (new Color(0.975, 0.006, $ph))->hex();
            $secondary = Color::ensureContrast((new Color(0.80, 0.015, $ph))->hex(), $bg, 7.0);
            $muted = Color::ensureContrast((new Color(0.70, 0.015, $ph))->hex(), $bg, 4.5);
            $primary = Color::valid($s['primary_dark'] ?? null) ? $s['primary_dark'] : $p->with(0.46, max($p->c, 0.09))->hex();
            $accent = Color::valid($s['accent_dark'] ?? null) ? $s['accent_dark'] : $a->with(max(0.76, min($a->l, 0.82)), $a->c * 0.92)->hex();
            $surfaceDark = (new Color(0.13, 0.02, $ph))->hex();
            $surfaceDarkRaised = (new Color(0.18, 0.024, $ph))->hex();
            $surfaceDeep = (new Color(0.10, 0.018, $ph))->hex();
            $accentTint = $a->with(0.30, 0.06)->hex();
            $success = '#5BC495';
            $successText = '#6FD3A6';
            $successTint = '#12372B';
            $error = '#F0787A';
            $errorText = '#FF9A9C';
            $shadowInk = '#000000';
            $shadow = ['sm' => '0 0 0 1px rgb(255 255 255 / .06)', 'md' => '0 0 0 1px rgb(255 255 255 / .07), 0 8px 24px rgb(0 0 0 / .35)', 'lg' => '0 0 0 1px rgb(255 255 255 / .08), 0 22px 48px rgb(0 0 0 / .5)'];
            $imgFilter = 'brightness(.92)';
        } else {
            $bg = '#FFFFFF';
            $alt = (new Color(0.978, $tone['c'], $tone['h']))->hex();
            $surface = '#FFFFFF';
            $raised = '#FFFFFF';
            $border = (new Color(0.91, 0.012, $tone['h']))->hex();
            $strong = Color::ensureContrast((new Color(0.70, 0.02, $tone['h']))->hex(), '#FFFFFF', 3.0);
            $heading = $p->l <= 0.34 ? $p->hex() : $p->with(0.2, min($p->c, 0.05))->hex();
            $text = $p->with(0.24, min($p->c, 0.035))->hex();
            $secondary = Color::ensureContrast($p->with(0.42, min($p->c, 0.03))->hex(), $alt, 7.0);
            $muted = Color::ensureContrast($p->with(0.5, min($p->c, 0.03))->hex(), $alt, 4.6);
            $primary = $s['primary'];
            $accent = $s['accent'];
            $surfaceDark = $p->l <= 0.32 ? $p->hex() : $p->with(0.22, min($p->c, 0.06))->hex();
            $dk = Color::fromHex($surfaceDark);
            $surfaceDarkRaised = $dk->shift(0.06)->hex();
            $surfaceDeep = $dk->shift(-0.05)->hex();
            $accentTint = $a->with(0.945, $a->c * 0.3)->hex();
            $success = '#2E9E6B';
            $successText = '#1F7A50';
            $successTint = '#E6F5EE';
            $error = '#D64545';
            $errorText = '#B33232';
            $shadowInk = $dk->with(0.18, min($dk->c, 0.05))->hex();
            $shadow = ['sm' => '0 1px 2px color-mix(in srgb, var(--shadow-ink) 6%, transparent), 0 2px 8px color-mix(in srgb, var(--shadow-ink) 6%, transparent)',
                'md' => '0 1px 2px color-mix(in srgb, var(--shadow-ink) 5%, transparent), 0 6px 18px color-mix(in srgb, var(--shadow-ink) 8%, transparent)',
                'lg' => '0 2px 4px color-mix(in srgb, var(--shadow-ink) 5%, transparent), 0 20px 44px -14px color-mix(in srgb, var(--shadow-ink) 30%, transparent)'];
            $imgFilter = 'none';
        }

        $onPrimary = Color::readableOn($primary, $surfaceDark === '#FFFFFF' ? '#0B1220' : '#0B1220');
        $onAccent = Color::readableOn($accent);
        $accentText = Color::ensureContrast($accent, $alt, 4.5);
        $accentOnDark = Color::ensureContrast($accent, $surfaceDark, 4.5);
        $onDarkSoft = Color::ensureContrast((new Color(0.88, 0.014, $ph))->hex(), $surfaceDark, 7.0);

        return [
            '--color-primary' => $primary, '--color-primary-hover' => Color::fromHex($primary)->shift(Color::fromHex($primary)->l < 0.5 ? 0.07 : -0.07)->hex(), '--color-on-primary' => $onPrimary,
            '--color-primary-tint' => Color::fromHex($primary)->with($mode === 'dark' ? 0.28 : 0.95, min(Color::fromHex($primary)->c, 0.04))->hex(),
            '--color-accent' => $accent, '--color-accent-hover' => Color::fromHex($accent)->shift($mode === 'dark' ? 0.05 : -0.06)->hex(), '--color-on-accent' => $onAccent,
            '--color-accent-text' => $accentText, '--color-accent-on-dark' => $accentOnDark, '--color-accent-tint' => $accentTint,
            '--color-bg' => $bg, '--color-bg-alt' => $alt, '--color-surface' => $surface, '--color-surface-raised' => $raised,
            '--color-dark-surface' => $surfaceDark, '--color-dark-surface-raised' => $surfaceDarkRaised, '--color-dark-surface-deep' => $surfaceDeep,
            '--color-text' => $text, '--color-heading' => $heading, '--color-text-secondary' => $secondary, '--color-text-muted' => $muted,
            '--color-on-dark' => '#FFFFFF', '--color-on-dark-soft' => $onDarkSoft,
            '--color-border' => $border, '--color-border-strong' => $strong,
            '--color-success' => $success, '--color-success-text' => $successText, '--color-success-tint' => $successTint,
            '--color-error' => $error, '--color-error-text' => $errorText,
            '--color-star' => Color::ensureContrast($accent, $mode === 'dark' ? $bg : '#FFFFFF', 3.0),
            '--color-whatsapp' => $mode === 'dark' ? '#25D366' : '#1FA855',
            '--shadow-ink' => $shadowInk, '--shadow-sm' => $shadow['sm'], '--shadow-md' => $shadow['md'], '--shadow-lg' => $shadow['lg'],
            '--img-filter' => $imgFilter,
        ];
    }

    /** @param  array<string, string>  $vars */
    private function vars(array $vars): string
    {
        return implode('', array_map(fn ($k, $v) => "{$k}:{$v};", array_keys($vars), $vars));
    }

    /**
     * Contrast checks for the choices, in both modes, with a fix where one is needed.
     *
     * @param  array<string, mixed>  $s
     * @return list<array{label: string, mode: string, ratio: float, ok: bool, message: string, suggest: ?string}>
     */
    public function report(array $s): array
    {
        $out = [];
        $add = function (string $label, string $mode, string $fg, string $bg, string $okMsg, string $badMsg, ?string $suggest = null, float $min = 4.5) use (&$out) {
            $ratio = round(Color::contrast($fg, $bg), 2);
            $out[] = ['label' => $label, 'mode' => $mode, 'ratio' => $ratio, 'ok' => $ratio >= $min, 'message' => $ratio >= $min ? $okMsg : $badMsg, 'suggest' => $ratio >= $min ? null : $suggest];
        };

        foreach (['light', 'dark'] as $mode) {
            $t = $this->tokens($s, $mode);
            $baseAccent = $mode === 'dark' ? $t['--color-accent'] : $s['accent'];
            $basePrimary = $mode === 'dark' ? $t['--color-primary'] : $s['primary'];
            $add('Body text on the page', $mode, $t['--color-text'], $t['--color-bg'], 'Easy to read.', 'Body text is too faint.');
            $add('Secondary text on tinted sections', $mode, $t['--color-text-secondary'], $t['--color-bg-alt'], 'Easy to read.', 'Secondary text is too faint.');
            $add('Button text on the primary colour', $mode, $t['--color-on-primary'], $basePrimary, 'Readable.', 'Text on primary buttons is hard to read.', Color::ensureContrast($basePrimary, $t['--color-on-primary'] === '#FFFFFF' ? '#FFFFFF' : '#0B1220'));
            $add('Button text on the accent colour', $mode, $t['--color-on-accent'], $baseAccent, 'Readable.', 'Text on accent buttons is hard to read. Pick a lighter or darker accent.', Color::ensureContrast($baseAccent, $t['--color-on-accent']));
            $rawOnLight = Color::contrast($baseAccent, $t['--color-bg-alt']);
            $add('Accent used as text', $mode, $t['--color-accent-text'], $t['--color-bg-alt'], $rawOnLight >= 4.5 ? 'Your accent is readable as text.' : 'Your accent is too light for small text, so the site uses a darker shade of it automatically for text.', 'Accent text is hard to read.', null);
            $add('Accent on dark sections', $mode, $t['--color-accent-on-dark'], $t['--color-dark-surface'], 'Readable.', 'Accent is hard to read on the dark sections.');
            $add('Soft white text on dark sections', $mode, $t['--color-on-dark-soft'], $t['--color-dark-surface'], 'Readable.', 'Text on dark sections is too faint.');
        }

        return $out;
    }

    /** @param  array<string, mixed>  $theme */
    public function save(array $theme, ?int $userId = null): void
    {
        $theme = $this->clean($theme);
        $history = json_decode((string) Setting::get(self::HISTORY), true);
        $history = is_array($history) ? $history : [];
        if (Setting::get(self::KEY)) {   // keep what was live before this save
            array_unshift($history, ['at' => now()->toIso8601String(), 'by' => $userId, 'theme' => $this->settings()]);
        }
        Setting::setMany([self::KEY => json_encode($theme), self::HISTORY => json_encode(array_slice($history, 0, 10))]);
    }

    /** @return list<array{at: string, by: ?int, theme: array<string, mixed>}> */
    public function history(): array
    {
        $h = json_decode((string) Setting::get(self::HISTORY), true);

        return is_array($h) ? $h : [];
    }
}
