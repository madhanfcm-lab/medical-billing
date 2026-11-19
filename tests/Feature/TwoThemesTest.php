<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\BrandAccent;
use App\Support\Color;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/**
 * Transformation A-1: exactly two themes (Light and Dark) everywhere, one persistent switcher, static website tokens
 * plus one brand accent colour. Replaces the old ThemeTest (website theme engine, deleted on purpose); the colour-maths
 * and "tokens only" stylesheet checks of that test are kept below.
 */
class TwoThemesTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    // ---- kept from the old ThemeTest -------------------------------------------------------------------------------

    public function test_colours_round_trip_through_oklch_and_contrast_is_wcag(): void
    {
        foreach (['#C9952B', '#0B1B33', '#0E4D55', '#FFFFFF', '#808080'] as $hex) {
            $this->assertSame($hex, Color::fromHex($hex)->hex());
        }
        $this->assertEqualsWithDelta(21.0, Color::contrast('#000000', '#FFFFFF'), 0.01);
        $this->assertGreaterThanOrEqual(4.5, Color::contrast(Color::ensureContrast('#C9952B', '#FFFFFF'), '#FFFFFF'));
        $this->assertSame('#FFFFFF', Color::readableOn('#0B1B33'));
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

    // ---- exactly two themes ----------------------------------------------------------------------------------------

    public function test_the_old_theme_engine_and_appearance_screen_are_gone(): void
    {
        foreach (['app/Services/ThemeService.php', 'config/theme.php', 'app/Http/Controllers/Website/AppearanceController.php', 'resources/views/website-admin/appearance.blade.php', 'tests/Feature/ThemeTest.php'] as $path) {
            $this->assertFileDoesNotExist(base_path($path));
        }
        $this->assertFalse(class_exists('App\\Services\\ThemeService'));
        foreach (Route::getRoutes() as $route) {
            $this->assertStringStartsNotWith('website.appearance', (string) $route->getName());
        }
        $this->actingAs($this->admin)->get('/website/appearance')->assertNotFound();
    }

    public function test_the_stylesheets_define_only_light_and_dark(): void
    {
        foreach (['public/css/app.css', 'public/css/site.css'] as $file) {
            $css = file_get_contents(base_path($file));
            preg_match_all('/\[data-theme=["\']([a-z]+)["\']\]/', $css, $m);
            $this->assertEqualsCanonicalizing(['dark', 'light'], array_values(array_unique($m[1])), $file);
            $this->assertDoesNotMatchRegularExpression('/navy|emerald|ambient/i', $css, $file);
        }
        $js = file_get_contents(public_path('js/theme.js'));
        $this->assertStringContainsString("'clinic_theme'", $js);
        $this->assertDoesNotMatchRegularExpression('/emerald|ambient|\'navy\'/', $js);
    }

    public function test_no_navy_emerald_ambient_or_theme_engine_leftovers_in_first_party_code(): void
    {
        $self = basename(__FILE__);
        $hits = [];
        foreach (['app', 'config', 'routes', 'resources', 'public/js', 'public/css', 'database/seeders', 'tests'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (! $f->isFile() || ! preg_match('/\.(php|js|css)$/', $f->getFilename()) || in_array($f->getFilename(), [$self, 'EnglishOnlyTest.php'], true)) {
                    continue;
                }
                if (preg_match('/\bnavy\b|\bemerald\b|\bambient\b|ThemeService|\bLocales\b|SetLocale|LocaleController|lang\/(ta|hi)\b/i', file_get_contents($f->getPathname()), $m)) {
                    $hits[] = str_replace(base_path().'/', '', $f->getPathname()).' => '.$m[0];
                }
            }
        }
        // routes/web.php still names the removed controller until the integrator removes it; everything else must be clean
        $hits = array_values(array_filter($hits, fn ($h) => ! str_starts_with($h, 'routes/web.php')));
        $this->assertSame([], $hits);
    }

    public function test_every_surface_carries_the_light_dark_boot_script_and_one_switch(): void
    {
        $pages = [
            'staff' => $this->actingAs($this->admin)->get('/dashboard'),
            'profile' => $this->actingAs($this->admin)->get('/profile'),
        ];
        auth()->logout();
        $pages += [
            'login' => $this->get('/login'),
            'website' => $this->get('/'),
            'portal login' => $this->get('/patient/login'),
            'not found' => $this->get('/no-such-page'),
        ];
        foreach ($pages as $name => $res) {
            $html = $res->getContent();
            $this->assertStringContainsString("localStorage.getItem('clinic_theme')==='dark'", $html, "$name has the no-flash script");
            $this->assertStringNotContainsString('site-theme', $html, $name);
            $this->assertStringNotContainsString('js-theme-pick', $html, $name);
            if ($name !== 'profile') {
                $this->assertSame(1, substr_count($html, 'data-theme-toggle'), "$name has exactly one switch");
            }
            $this->assertStringContainsString('js/theme.js', $html, $name);
        }
        $profile = $pages['profile']->getContent();
        $this->assertSame(2, substr_count($profile, 'js-theme-card'));
        $this->assertStringContainsString('data-theme-val="light"', $profile);
        $this->assertStringContainsString('data-theme-val="dark"', $profile);
    }

    public function test_the_boot_script_treats_old_or_unknown_stored_values_as_light(): void
    {
        // the only way to get dark is the exact value "dark"; the snippet is one expression, so check its shape
        $boot = file_get_contents(resource_path('views/partials/theme-boot.blade.php'));
        $this->assertStringContainsString("localStorage.getItem('clinic_theme')==='dark'?'dark':'light'", $boot);
        $js = file_get_contents(public_path('js/theme.js'));
        $this->assertStringContainsString("v === 'dark' ? 'dark' : 'light'", $js);
    }

    // ---- brand accent ----------------------------------------------------------------------------------------------

    public function test_the_default_accent_adds_nothing_and_the_static_tokens_already_match(): void
    {
        $this->assertSame('', app(BrandAccent::class)->css());
        $this->assertSame(BrandAccent::DEFAULT, app(BrandAccent::class)->current());
        $this->assertStringContainsString('--color-accent:'.BrandAccent::DEFAULT, file_get_contents(public_path('css/site.css')));
        $this->get('/')->assertOk()->assertDontSee('brand-accent', false);
    }

    public function test_any_accent_gives_readable_tokens_in_both_modes(): void
    {
        $svc = app(BrandAccent::class);
        $light = ['alt' => '#FBF7EF', 'deep' => '#0B1B33'];
        $dark = ['alt' => '#111721', 'deep' => '#04070F'];
        foreach (['#C9952B', '#FFFF00', '#FFFFFF', '#000000', '#0E4D55', '#FF00FF', '#2E9E6B', '#808080'] as $hex) {
            foreach (['light' => $light, 'dark' => $dark] as $mode => $s) {
                $t = $svc->tokens($hex, $mode);
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-on-accent'], $t['--color-accent']), "$hex on-accent $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-accent-text'], $s['alt']), "$hex accent text $mode");
                $this->assertGreaterThanOrEqual(4.5, Color::contrast($t['--color-accent-on-dark'], $s['deep']), "$hex accent on dark $mode");
            }
        }
        $this->assertSame('', $svc->css('not-a-colour'));
    }

    public function test_a_clinic_accent_reaches_the_website_portal_and_error_pages_for_both_modes(): void
    {
        Setting::setMany(['brand_accent' => '#0E4D55']);
        foreach (['/', '/about', '/patient/login', '/no-such-page'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertStringContainsString('<style id="brand-accent">', $html, $url);
            $this->assertStringContainsString('--color-accent:#0E4D55', $html, $url);
            $this->assertStringContainsString('[data-theme="dark"]{', $html, $url);
        }
    }

    public function test_the_admin_changes_the_brand_colour_on_the_settings_screen(): void
    {
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('name="brand_accent"', false);

        $base = ['hospital_name' => 'Test Clinic', 'invoice_prefix' => 'INV', 'receipt_prefix' => 'RCP', 'patient_prefix' => 'PAT'];
        $this->actingAs($this->admin)->put('/settings', $base + ['brand_accent' => '#1a73e8'])->assertSessionHasNoErrors();
        $this->assertSame('#1A73E8', Setting::get('brand_accent'));

        $this->actingAs($this->admin)->put('/settings', $base + ['brand_accent' => 'blue'])->assertSessionHasErrors('brand_accent');
        $this->assertSame('#1A73E8', Setting::get('brand_accent'));

        $this->actingAs(User::factory()->create()->assignRole('receptionist'))->put('/settings', $base + ['brand_accent' => '#000000'])->assertForbidden();
        $this->assertSame('#1A73E8', Setting::get('brand_accent'));
    }

    // ---- migration 2027_01_01_100002 --------------------------------------------------------------------------------

    private function migration(): object
    {
        return require database_path('migrations/2027_01_01_100002_copy_site_theme_accent_to_brand_accent.php');
    }

    public function test_the_migration_copies_each_organizations_accent_and_keeps_the_old_rows(): void
    {
        DB::table('settings')->where('key', 'brand_accent')->delete();
        $orgA = DB::table('organizations')->value('id');
        $orgB = DB::table('organizations')->insertGetId(['name' => 'B', 'created_at' => now(), 'updated_at' => now()] + $this->orgExtras());
        $orgC = DB::table('organizations')->insertGetId(['name' => 'C', 'created_at' => now(), 'updated_at' => now()] + $this->orgExtras());
        $orgD = DB::table('organizations')->insertGetId(['name' => 'D', 'created_at' => now(), 'updated_at' => now()] + $this->orgExtras());
        $put = fn ($org, $key, $value) => DB::table('settings')->insert(['organization_id' => $org, 'key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        $put($orgA, 'site_theme', json_encode(['preset' => 'custom', 'accent' => '#0e4d55', 'tone' => 'cool', 'glass' => true]));
        $put($orgA, 'site_theme_history', json_encode([['at' => 'x', 'theme' => ['accent' => '#111111']]]));
        $put($orgB, 'site_theme', json_encode(['accent' => 'javascript:alert(1)']));      // invalid: default
        $put($orgC, 'site_theme', 'not json at all');                                     // unreadable: default
        // orgD has no site_theme: gets nothing (the setting default applies)
        $put($orgD, 'brand_accent', '#123456');
        $put($orgD, 'site_theme', json_encode(['accent' => '#ABCDEF']));                  // already has one: untouched

        $before = DB::table('settings')->count();
        $this->migration()->up();

        $get = fn ($org) => DB::table('settings')->where('organization_id', $org)->where('key', 'brand_accent')->value('value');
        $this->assertSame('#0E4D55', $get($orgA));
        $this->assertSame('#C9952B', $get($orgB));
        $this->assertSame('#C9952B', $get($orgC));
        $this->assertSame('#123456', $get($orgD));
        $this->assertSame($before + 3, DB::table('settings')->count());
        // old rows are kept, unread, unchanged
        $this->assertSame(4, DB::table('settings')->where('key', 'site_theme')->count());
        $this->assertSame(1, DB::table('settings')->where('key', 'site_theme_history')->count());
        $this->assertStringContainsString('#0e4d55', DB::table('settings')->where('organization_id', $orgA)->where('key', 'site_theme')->value('value'));

        $this->migration()->up();   // idempotent
        $this->assertSame($before + 3, DB::table('settings')->count());

        $this->migration()->down();
        $this->assertSame(0, DB::table('settings')->where('key', 'brand_accent')->count());
        $this->assertSame(4, DB::table('settings')->where('key', 'site_theme')->count());
    }

    /** the NOT NULL columns of organizations beyond name/slug, with harmless values */
    private function orgExtras(): array
    {
        $extras = [];
        foreach (DB::getSchemaBuilder()->getColumns('organizations') as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! in_array($c['name'], ['id', 'name', 'created_at', 'updated_at'], true)) {
                $extras[$c['name']] = str_contains(strtolower($c['type']), 'int') || str_contains(strtolower($c['type']), 'bool') ? 1 : 'x';
            }
        }

        return $extras;
    }
}
