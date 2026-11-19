<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Enquiry;
use App\Models\Organization;
use App\Models\Setting;
use App\Services\OrganizationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bare address is a Coming soon page; each clinic's website and sign-in live under its own name in the path (yourapp.com/harya). */
class ClinicPathSitesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $harya;

    private Organization $other;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clinic.root_page' => 'coming_soon', 'app.name' => 'Clinic Platform']);   // the Coming soon page shows the product name, not a clinic's
        $first = Organization::query()->firstOrFail();   // the placeholder "My Clinic", no web address
        $this->harya = $this->makeClinic('Harya Dental Care', 'harya', 'Kundrathur, Chennai');
        $this->other = $this->makeClinic('Beta Physio', 'beta', 'Pune, Maharashtra');
        $this->assertNull($first->subdomain);
    }

    private function makeClinic(string $name, string $slug, string $location): Organization
    {
        $org = Organization::create(['name' => $name, 'max_branches' => 1, 'is_active' => true]);
        $org->forceFill(['subdomain' => $slug])->save();
        $branch = new Branch(['name' => $name.' Main', 'code' => 'MAIN', 'is_active' => true, 'show_on_website' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
        Setting::setMany(['hospital_name' => $name, 'site_name' => $name, 'site_location' => $location, 'site_phone' => '+91 99999 '.random_int(10000, 99999)], $org->id);

        return $org;
    }

    public function test_the_bare_address_says_coming_soon_and_the_clinic_pages_are_not_there(): void
    {
        $this->get('/')->assertOk()->assertSee('Coming soon')->assertDontSee('Harya Dental Care')->assertDontSee('Beta Physio');

        foreach (['/about', '/treatments', '/book', '/gallery', '/blog', '/team', '/privacy', '/sitemap.xml'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_no_setting_shows_the_first_clinic_at_an_address_that_names_none(): void
    {
        config(['clinic.root_page' => 'clinic']);   // the removed value: it must behave as coming_soon, never as "first clinic"

        $this->get('/')->assertOk()->assertSee('Coming soon')->assertDontSee('Harya Dental Care')->assertDontSee('Beta Physio');
        $this->get('/about')->assertNotFound();
    }

    public function test_a_clinic_site_answers_under_its_name_and_shows_only_its_own_content(): void
    {
        $this->get('/harya')->assertOk()->assertSee('Kundrathur, Chennai')->assertDontSee('Pune, Maharashtra');
        $this->get('/beta')->assertOk()->assertSee('Pune, Maharashtra')->assertDontSee('Kundrathur, Chennai');

        foreach (['/about', '/treatments', '/book', '/blog', '/team', '/privacy', '/contact'] as $path) {   // /gallery answers 404 until the clinic has photos
            $this->get('/harya'.$path)->assertOk($path);
        }
    }

    public function test_links_on_a_clinic_site_keep_the_clinic_name_but_assets_do_not(): void
    {
        $html = $this->get('/harya')->assertOk()->getContent();

        $this->assertStringContainsString('href="http://localhost/harya/about"', $html);
        $this->assertStringContainsString('href="http://localhost/harya/book"', $html);
        $this->assertStringContainsString('http://localhost/css/site.css', $html);
        $this->assertStringNotContainsString('/harya/css/', $html);
        $this->assertStringNotContainsString('/harya/js/', $html);
        $this->assertStringNotContainsString('/beta/', $html);
    }

    public function test_the_forced_address_does_not_leak_into_the_next_request(): void
    {
        $this->get('/harya')->assertOk();
        $html = $this->get('/')->assertOk()->getContent();   // the bare address right afterwards

        $this->assertStringContainsString('Coming soon', $html);
        $this->assertStringNotContainsString('/harya', $html);
        $this->assertStringContainsString('http://localhost/login', $html);
    }

    public function test_a_clinics_sign_in_page_is_under_its_name_and_staff_pages_still_work_at_the_root(): void
    {
        $this->get('/harya/login')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_an_enquiry_sent_from_a_clinic_site_is_saved_for_that_clinic(): void
    {
        $this->post('/harya/enquiry', ['name' => 'Asha Verma', 'phone' => '9876543210', 'message' => 'I would like to book a check-up.', 'consent' => '1'])->assertRedirect();

        $enquiry = Enquiry::query()->withoutGlobalScopes()->latest('id')->first();
        $this->assertNotNull($enquiry);
        $this->assertSame($this->harya->id, $enquiry->organization_id);
    }

    public function test_unknown_names_and_platform_words_are_never_taken_for_a_clinic(): void
    {
        $this->get('/nosuch')->assertNotFound();

        // A clinic can never be named after a platform page, and even if one were (old data), the platform page wins.
        $shadow = $this->makeClinic('Dash', 'dashboard', 'Nowhere');
        $this->assertSame('dashboard', $shadow->subdomain);
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/login')->assertOk();
    }

    public function test_reserved_words_cannot_be_chosen_as_a_clinic_address(): void
    {
        foreach (['login', 'dashboard', 'patients', 'about', 'platform', 'api'] as $word) {
            $this->assertContains($word, Organization::RESERVED_SUBDOMAINS);
        }
    }

    public function test_the_site_address_is_shown_as_a_path_when_there_is_no_base_domain(): void
    {
        $this->assertSame('http://localhost/harya', $this->harya->siteUrl());
        $this->assertNull(Organization::query()->orderBy('id')->firstOrFail()->siteUrl());   // no web address yet
    }

    public function test_a_new_clinic_gets_an_address_automatically(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $org = app(OrganizationService::class)->create(
            ['clinic_name' => 'Sunrise Eye Care', 'admin_name' => 'Admin', 'email' => 'sun@example.com', 'password' => 'Secret-12345'], 1,
        )['organization'] ?? null;

        $this->assertNotNull($org);
        $this->assertSame('sunrise-eye-care', $org->subdomain);
    }
}
