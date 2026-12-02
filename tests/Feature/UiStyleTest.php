<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The selectable visual styles: saved per user, applied by <html data-style>, and defined for every mode in themes.css. */
class UiStyleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('admin');
    }

    public function test_the_style_is_saved_on_the_account_and_rendered_on_every_page(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('data-style="', false);   // nothing chosen: the original design

        $this->postJson('/profile/appearance', ['style' => 'glass'])->assertOk()->assertJson(['ok' => true, 'style' => 'glass']);
        $this->assertSame('glass', $user->fresh()->ui_style);

        $this->actingAs($user->fresh());   // each real request loads the user afresh
        foreach (['/dashboard', '/profile', '/patients'] as $path) {
            $this->get($path)->assertOk()->assertSee('<html lang="en" data-style="glass"', false);
        }
    }

    public function test_choosing_classic_or_an_unknown_style(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->postJson('/profile/appearance', ['style' => 'ocean'])->assertOk();
        $this->postJson('/profile/appearance', ['style' => 'classic'])->assertOk();
        $this->get('/dashboard')->assertDontSee('data-style="', false);   // classic means no attribute

        $this->postJson('/profile/appearance', ['style' => 'neon'])->assertStatus(422)->assertJsonValidationErrors('style');
        $this->postJson('/profile/appearance', [])->assertStatus(422);
        $this->assertSame('classic', $user->fresh()->ui_style);
    }

    public function test_each_person_has_their_own_style_and_a_guest_cannot_set_one(): void
    {
        $a = $this->admin();
        $b = User::factory()->create()->assignRole('receptionist');
        $this->actingAs($a)->postJson('/profile/appearance', ['style' => 'indigo'])->assertOk();
        $this->actingAs($b)->get('/dashboard')->assertDontSee('data-style="', false);
        $this->postJson('/profile/appearance', ['style' => 'warm'])->assertOk();
        $this->assertSame('indigo', $a->fresh()->ui_style);
        $this->assertSame('warm', $b->fresh()->ui_style);

        auth()->logout();
        $this->postJson('/profile/appearance', ['style' => 'ocean'])->assertStatus(401);
        $this->assertSame('indigo', $a->fresh()->ui_style);
    }

    public function test_saving_a_style_does_not_touch_the_audit_log_or_anything_else_about_the_user(): void
    {
        $user = $this->admin();
        $before = \Illuminate\Support\Facades\DB::table('activity_logs')->count();
        $name = $user->name;
        $this->actingAs($user)->postJson('/profile/appearance', ['style' => 'apple'])->assertOk();
        $this->assertSame($before, \Illuminate\Support\Facades\DB::table('activity_logs')->count());
        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_the_profile_page_offers_every_style_with_previews(): void
    {
        $page = $this->actingAs($this->admin())->get('/profile')->assertOk();
        foreach (ui_styles() as $id => $style) {
            $page->assertSee('data-style-val="'.$id.'"', false)->assertSee($style['name']);
        }
        $page->assertSee('data-style="glass" data-theme="light"', false)->assertSee('data-style="glass" data-theme="dark"', false);
    }

    public function test_the_boot_script_and_stylesheet_are_on_staff_sign_in_portal_and_error_pages(): void
    {
        $this->get('/login')->assertOk()->assertSee('css/themes.css', false)->assertSee('clinic_style', false)->assertSee('data-style-val="glass"', false);
        foreach (['portal/layout', 'portal/login', 'errors/404', 'errors/500'] as $view) {
            $this->assertStringContainsString('css/themes.css', (string) file_get_contents(resource_path('views/'.$view.'.blade.php')), "{$view} does not load themes.css");
        }
        $this->get('/no-such-page-here')->assertNotFound()->assertSee('css/themes.css', false);
    }

    public function test_every_style_is_defined_for_light_and_dark_and_no_style_redefines_a_status_colour(): void
    {
        $css = file_get_contents(public_path('css/themes.css'));
        foreach (array_keys(ui_styles()) as $id) {
            if ($id === config('ui_styles.default')) {
                continue;
            }
            foreach (['light', 'dark'] as $mode) {
                $this->assertStringContainsString('[data-style="'.$id.'"][data-theme="'.$mode.'"] {', $css, "{$id} has no {$mode} tokens");
            }
        }
        // Success, warning, danger and pending must mean the same thing in every style, so no style may set them.
        $this->assertDoesNotMatchRegularExpression('/--(ok|bad|warn|info)-(50|100|600|700)\s*:/', $css);
        // ... and every style must set the tokens the whole interface reads.
        foreach (['--bg:', '--surface:', '--ink-900:', '--brand-600:', '--brand-700:', '--line:', '--sidebar-bg:', '--sidebar-color:', '--topbar-bg:', '--ring:', '--chart-1:'] as $token) {
            $this->assertGreaterThanOrEqual(8, substr_count($css, $token), "{$token} is missing from a style");
        }
    }

    public function test_glass_is_limited_to_navigation_floating_panels_and_selected_tiles(): void
    {
        $css = file_get_contents(public_path('css/themes.css'));
        preg_match_all('/\[data-style="glass"\]\s+([^{,]+)[^{]*\{[^}]*backdrop-filter/s', $css, $m);
        $targets = implode(' ', $m[1] ?? []);
        foreach ([' table', ' .form-control', ' .card ', ' td', ' .prescription'] as $never) {
            $this->assertStringNotContainsString($never, ' '.$targets.' ', "backdrop blur must not be applied to {$never}");
        }
        $this->assertStringContainsString('prefers-reduced-transparency', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
    }
}
