<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 10A: the mobile assets exist, are included on staff pages, and the responsive partials still render. */
class MobileAssetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_mobile_assets_exist_and_stay_inside_media_queries(): void
    {
        $css = file_get_contents(public_path('css/modules/mobile.css'));
        $this->assertFileExists(public_path('js/modules/mobile.js'));
        // desktop must stay untouched: every rule sits inside a width query (only the html.mobile-menu-open lock is top level, and it is inert without the class)
        $outside = preg_replace('/@media[^{]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/s', '', preg_replace('#/\*.*?\*/#s', '', $css));
        $this->assertSame('html.mobile-menu-open, html.mobile-menu-open body { overflow: hidden; }', trim(preg_replace('/\s+/', ' ', $outside)));
        $this->assertStringContainsString('min-height: 44px', $css);
    }

    public function test_staff_pages_load_the_mobile_assets_and_viewport(): void
    {
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('css/modules/mobile.css', false)
            ->assertSee('js/modules/mobile.js', false)
            ->assertSee('width=device-width, initial-scale=1', false)
            ->assertSee('id="sidebarToggle"', false)
            ->assertSee('class="topbar"', false)
            ->assertSee('id="sidebarBackdrop"', false);
    }

    public function test_key_list_and_form_screens_render_with_the_responsive_shell(): void
    {
        $admin = User::factory()->create()->assignRole('admin');

        foreach (['/patients', '/appointments', '/invoices/create', '/payments', '/reports', '/appointments/calendar'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('css/modules/mobile.css', false);
        }
    }
}
