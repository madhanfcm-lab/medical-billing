<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** What a clinic's public website calls itself and which number it shows, and that documents and staff screens are left alone. */
class WebsitePublicIdentityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private const PAGES = ['', '/about', '/treatments', '/contact', '/book', '/privacy', '/team', '/technology', '/patient-resources'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['clinic.root_page' => 'coming_soon']);
        $this->org = Organization::create(['name' => 'harya', 'max_branches' => 2, 'is_active' => true]);
        $this->org->forceFill(['subdomain' => 'harya', 'primary_specialty' => 'dental', 'specialty_state' => 'confirmed'])->save();
        $branch = new Branch(['name' => 'Main Branch', 'code' => 'MAIN', 'is_active' => true, 'show_on_website' => true, 'slug' => 'main-branch']);
        $branch->organization_id = $this->org->id;
        $branch->save();
        Setting::setMany(['hospital_name' => 'harya', 'site_name' => 'Harya Dental Care', 'site_location' => 'Kundrathur, Chennai',
            'site_phone' => '+91 77082 34312', 'site_public_phone' => '+91 77082 34312'], $this->org->id);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id])->assignRole('admin');
        $this->admin->branches()->sync([$branch->id]);
    }

    public function test_every_public_page_uses_the_website_name_not_the_clinic_name(): void
    {
        foreach (self::PAGES as $path) {
            $html = $this->get('/harya'.$path)->assertOk()->getContent();
            $this->assertStringContainsString('Harya Dental Care', $html, $path);
            $this->assertDoesNotMatchRegularExpression('/(About|at|of|Meet the dentists at) harya\b/', strip_tags($html), "{$path} still prints the clinic name");
            $this->assertStringNotContainsString('<title>harya', $html);
        }
        $this->get('/harya/treatments')->assertSee('<meta property="og:site_name" content="Harya Dental Care">', false);
    }

    public function test_a_clinic_with_no_website_name_keeps_showing_its_clinic_name(): void
    {
        Setting::query()->withoutGlobalScopes()->where('organization_id', $this->org->id)->where('key', 'site_name')->delete();
        \Illuminate\Support\Facades\Cache::flush();

        $this->get('/harya')->assertOk()->assertSee('harya')->assertDontSee('Harya Dental Care');

        Setting::setMany(['site_name' => ''], $this->org->id);   // an empty website name is "not set" too
        $this->get('/harya')->assertOk()->assertDontSee('Harya Dental Care')->assertSee('harya');
    }

    public function test_the_public_phone_reaches_call_buttons_whatsapp_and_structured_data(): void
    {
        Setting::setMany(['site_public_phone' => '+91 77082 34312'], $this->org->id);

        foreach (['/harya', '/harya/contact', '/harya/branches/main-branch'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('href="tel:+917708234312"', $html, "{$url} call button");
            $this->assertStringContainsString('+91 77082 34312', $html, "{$url} shown number");
            $this->assertStringNotContainsString('70105', $html, "{$url} still shows the old number");
            $this->assertStringNotContainsString('7010544791', $html, "{$url} still links the old number");
        }
        $home = $this->get('/harya')->getContent();
        $this->assertStringContainsString('https://wa.me/917708234312', $home);   // WhatsApp follows the public phone when no separate WhatsApp number is set
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $home, $m);
        $ld = implode(' ', $m[1]);
        $this->assertStringContainsString('77082', $ld);
        $this->assertStringNotContainsString('70105', $ld);
    }

    public function test_documents_and_staff_screens_keep_the_clinic_name(): void
    {
        $this->actingAs($this->admin);
        $this->get('/dashboard')->assertOk()->assertSee('harya')->assertDontSee('Harya Dental Care');

        $header = view('partials.doc-header', ['docTitle' => 'INVOICE', 'docMeta' => 'INV-1', 'pdf' => false, 'branch' => null])->render();
        $this->assertStringContainsString('>harya<', $header);
        $this->assertStringNotContainsString('Harya Dental Care', $header);
        $this->assertSame('harya', setting('hospital_name'));
        Auth::logout();
    }
}
