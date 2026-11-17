<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\ThemeService;
use App\Support\Color;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Appearance system: colour maths, the tokens it writes into every page, the admin page and its history. */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    private function form(array $over = []): array
    {
        return array_merge(['primary' => '#0B1B33', 'accent' => '#C9952B', 'tone' => 'warm', 'mode' => 'system', 'show_toggle' => 1, 'glass' => 1, 'glass_intensity' => 55, 'glass_zones' => ['header', 'mbar', 'badges', 'tabs', 'modals'],
            'radius' => 'soft', 'font' => 'classic', 'motion' => 'full', 'page_transitions' => 1], $over);
    }

    public function test_colours_round_trip_through_oklch_and_contrast_is_wcag(): void
    {
        foreach (['#C9952B', '#0B1B33', '#0E4D55', '#FFFFFF', '#808080'] as $hex) {
            $this->assertSame($hex, Color::fromHex($hex)->hex());
        }
        $this->assertEqualsWithDelta(21.0, Color::contrast('#000000', '#FFFFFF'), 0.01);
        $this->assertGreaterThanOrEqual(4.5, Color::contrast(Color::ensureContrast('#C9952B', '#FFFFFF'), '#FFFFFF'));   // a light gold is darkened until it reads as text
        $this->assertSame('#FFFFFF', Color::readableOn('#0B1B33'));
    }

    public function test_any_colour_gives_a_balanced_readable_palette_in_both_modes(): void
    {
        $svc = app(ThemeService::class);
        foreach ([['#0B1B33', '#C9952B'], ['#0E4D55', '#D9822B'], ['#17163A', '#C8A24A'], ['#33475B', '#B07A4F'], ['#FF00FF', '#FFFF00'], ['#FFFFFF', '#FFFFFF']] as [$p, $a]) {
            $s = $svc->clean(['primary' => $p, 'accent' => $a]);
            foreach (['light', 'dark'] as $mode) {
                $t = $svc->tokens($s, $mode);
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-text'], $t['--color-bg']), "$p text $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-text-secondary'], $t['--color-bg-alt']), "$p secondary $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-accent-text'], $t['--color-bg-alt']), "$p accent text $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-on-primary'], $t['--color-primary']), "$p on-primary $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-on-accent'], $t['--color-accent']), "$p on-accent $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-on-dark-soft'], $t['--color-dark-surface']), "$p on-dark $mode");
            }
        }
    }

    public function test_dark_mode_is_a_real_palette_not_pure_black_or_inverted(): void
    {
        $t = app(ThemeService::class)->tokens(app(ThemeService::class)->clean([]), 'dark');
        $this->assertNotSame('#000000', $t['--color-bg']);
        $this->assertNotSame('#FFFFFF', $t['--color-text']);
        $this->assertTrue(Color::fromHex($t['--color-surface'])->l > Color::fromHex($t['--color-bg'])->l);   // higher layers are lighter
        $this->assertTrue(Color::fromHex($t['--color-surface-raised'])->l > Color::fromHex($t['--color-surface'])->l);
    }

    public function test_every_page_carries_the_theme_before_it_paints_and_the_defaults_need_no_setup(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<style id="theme-vars">', $html);
        $this->assertStringContainsString('--color-primary:#0B1B33', $html);
        $this->assertStringContainsString('[data-theme="dark"]{', $html);
        $this->assertStringContainsString('data-glass="on"', $html);
        $this->assertStringContainsString("localStorage.getItem('site-theme')", $html);                                         // light/dark applied before paint
        $this->assertLessThan(strpos($html, 'rel="stylesheet" id="theme-font"') + 9999, strpos($html, "localStorage.getItem('site-theme')"));
        $this->assertStringContainsString('data-theme-btn', $html);                                                              // the switch is shown by default
        foreach (['/about', '/treatments', '/blog', '/book', '/privacy', '/patient/login', '/no-such-page'] as $url) {
            $this->get($url)->assertSee('theme-vars', false);
        }
    }

    public function test_the_admin_saves_a_look_and_it_reaches_the_site_with_its_choices(): void
    {
        $this->actingAs($this->admin)->get('/website/appearance')->assertOk()->assertSee('Liquid glass')->assertSee('Navy &amp; Gold', false)->assertSee('Readability check');
        $this->put('/website/appearance', $this->form(['primary' => '#0E4D55', 'accent' => '#D9822B', 'preset' => 'teal-clinical', 'tone' => 'cool', 'mode' => 'dark', 'show_toggle' => 0, 'glass' => 0, 'radius' => 'round', 'font' => 'elegant', 'motion' => 'off', 'page_transitions' => 0]))
            ->assertSessionHasNoErrors();

        auth()->logout();
        $page = $this->get('/')->assertOk();
        $page->assertSee('--color-primary:#0E4D55', false)->assertSee('--radius-lg:28px', false)->assertSee('Playfair', false)->assertSee('data-glass="off"', false)->assertSee('data-motion="off"', false)->assertSee('data-mode="dark"', false)
            ->assertDontSee('data-theme-btn', false)->assertDontSee('@view-transition', false);
    }

    public function test_history_keeps_the_last_ten_and_can_restore_or_reset(): void
    {
        $this->actingAs($this->admin);
        foreach (range(1, 12) as $i) {
            $this->put('/website/appearance', $this->form(['primary' => sprintf('#%02X1B33', $i * 10)]))->assertSessionHasNoErrors();
        }
        $history = app(ThemeService::class)->history();
        $this->assertCount(10, $history);
        $this->assertSame('#6E1B33', $history[0]['theme']['primary']);   // newest first: the look that was live just before the last save

        $this->post('/website/appearance/restore/0')->assertSessionHas('success');
        $this->assertSame($history[0]['theme']['primary'], app(ThemeService::class)->settings()['primary']);
        $this->post('/website/appearance/reset')->assertSessionHas('success');
        $this->assertSame('#0B1B33', app(ThemeService::class)->settings()['primary']);
        $this->post('/website/appearance/restore/99')->assertNotFound();
    }

    public function test_preview_returns_the_servers_own_css_and_a_contrast_report_without_saving(): void
    {
        $r = $this->actingAs($this->admin)->postJson('/website/appearance/preview', $this->form(['accent' => '#FFEB3B']))->assertOk();
        $this->assertStringContainsString('--color-accent:#FFEB3B', $r->json('css'));
        $this->assertNotEmpty($r->json('report'));
        $this->assertNull(Setting::get('site_theme'));   // nothing was saved
        $bad = collect($r->json('report'))->firstWhere('label', 'Button text on the accent colour');
        $this->assertTrue($bad['ok']);   // the button text colour adapts, so a bright yellow still reads
    }

    public function test_bad_input_is_refused_or_cleaned_and_only_staff_may_change_it(): void
    {
        $this->actingAs($this->admin)->put('/website/appearance', $this->form(['primary' => 'javascript:alert(1)']))->assertSessionHasErrors('primary');
        $this->put('/website/appearance', $this->form(['motion' => 'wild']))->assertSessionHasErrors('motion');
        $clean = app(ThemeService::class)->clean(['primary' => 'red; } body{display:none', 'glass_zones' => ['header', 'bogus'], 'font' => 'x']);
        $this->assertSame('#0B1B33', $clean['primary']);
        $this->assertSame(['header'], $clean['glass_zones']);
        $this->assertSame('classic', $clean['font']);

        $this->actingAs(User::factory()->create()->assignRole('receptionist'))->get('/website/appearance')->assertForbidden();
    }

    public function test_the_stylesheet_uses_tokens_only_and_has_the_glass_fallbacks(): void
    {
        $css = file_get_contents(public_path('css/site.css'));
        $body = substr($css, strpos($css, '*, *::before'));
        $this->assertSame([], array_values(array_diff(array_unique(preg_match_all('/#[0-9A-Fa-f]{3,6}\b/', $body, $m) ? $m[0] : []), ['#000'])), 'a raw colour is left in site.css');
        $this->assertSame(0, preg_match_all('/rgba?\(/', $body));
        foreach (['@supports ((-webkit-backdrop-filter', 'prefers-reduced-transparency', 'prefers-reduced-motion', "data-motion='off'", '-webkit-backdrop-filter: blur(var(--glass-blur))'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }
}
