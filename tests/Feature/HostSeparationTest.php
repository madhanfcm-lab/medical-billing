<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** Marketing, app and admin hosts (docs/CONTRACTS.md section 1): who answers what, and that sessions never cross. */
class HostSeparationTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private const MARKETING = 'http://yourproduct.localhost';

    private const APP = 'http://app.yourproduct.localhost';

    private const ADMIN = 'http://admin.yourproduct.localhost';

    private function enforce(bool $on = true): void
    {
        config(['hosts.enforce' => $on, 'clinic.root_page' => 'coming_soon']);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    private function clinicNamed(string $slug): void
    {
        $org = Organization::create(['name' => 'Harya Dental Care', 'max_branches' => 1, 'is_active' => true]);
        $org->forceFill(['subdomain' => $slug])->save();
        $branch = new Branch(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true, 'show_on_website' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
    }

    public function test_marketing_host_serves_only_the_marketing_site_when_enforced(): void
    {
        $this->enforce();

        foreach (['/', '/features', '/specialties', '/pricing', '/how-it-works', '/about', '/book-a-demo', '/contact', '/faq', '/privacy-policy', '/terms-and-conditions', '/sitemap.xml', '/robots.txt'] as $path) {
            $this->get(self::MARKETING.$path)->assertOk();
        }

        // Clinic application, sign-in, portal, API, platform and the old clinic website do not exist here.
        foreach (['/login', '/start', '/patient/login', '/dashboard', '/platform/organizations', '/api/v1/patients', '/book', '/treatments', '/privacy', '/harya', '/up-not-here'] as $path) {
            $this->get(self::MARKETING.$path)->assertNotFound();
        }
        $this->post(self::MARKETING.'/webhooks/razorpay')->assertNotFound();
        $this->post(self::MARKETING.'/login', [])->assertNotFound();
    }

    public function test_www_redirects_to_the_bare_marketing_host(): void
    {
        $this->enforce();

        $this->get('http://www.yourproduct.localhost/pricing')->assertStatus(301)->assertRedirect(self::MARKETING.'/pricing');
        $this->get('http://www.yourproduct.localhost')->assertStatus(301)->assertRedirect(self::MARKETING.'/');
    }

    public function test_app_host_serves_the_clinic_application_and_nothing_else(): void
    {
        $this->enforce();
        config(['clinic.allow_signup' => true]);
        $this->clinicNamed('harya');

        $this->get(self::APP.'/login')->assertOk();
        $this->get(self::APP.'/start')->assertOk();
        $this->get(self::APP.'/patient/login')->assertNotFound();      // the patient sign-in belongs to a clinic's own address; the app host names no clinic
        $this->get(self::APP.'/dashboard')->assertRedirect();            // not signed in: sent to sign-in (the route exists)
        $this->get(self::APP.'/')->assertRedirect(self::APP.'/login');
        $this->post(self::APP.'/webhooks/razorpay')->assertStatus(400);   // reaches the webhook, which rejects the missing signature

        // Marketing pages, the old clinic website, path sites and platform routes answer 404.
        foreach (['/features', '/pricing', '/sitemap.xml', '/robots.txt', '/book', '/about', '/treatments', '/blog', '/harya', '/harya/login', '/platform/organizations', '/platform/demo-requests'] as $path) {
            $this->get(self::APP.$path)->assertNotFound();
        }
        $this->post(self::APP.'/enquiry')->assertNotFound();
        $this->post(self::APP.'/track')->assertNotFound();
    }

    public function test_platform_routes_do_not_exist_on_the_app_host_even_for_the_platform_owner(): void
    {
        $this->enforce();

        $this->actingAs($this->superAdmin())->get(self::APP.'/platform/organizations')->assertNotFound();
        $this->actingAs($this->superAdmin())->get(self::ADMIN.'/platform/organizations')->assertOk();
    }

    public function test_admin_host_serves_only_the_platform_panel_and_its_sign_in(): void
    {
        $this->enforce();

        $this->get(self::ADMIN.'/login')->assertOk();
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
        $this->get(self::ADMIN.'/platform/organizations')->assertRedirect();   // guests are sent to sign-in

        $admin = $this->superAdmin();
        foreach (['/platform/organizations', '/platform/payments', '/platform/activity', '/platform/demo-requests'] as $path) {
            $this->actingAs($admin)->get(self::ADMIN.$path)->assertOk();
        }
        $this->actingAs($admin)->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/platform/organizations');

        // Clinic routes, the portal, API, webhook, marketing pages and the old site do not exist on the admin host.
        foreach (['/dashboard', '/patients', '/invoices', '/start', '/patient/login', '/api/v1/patients', '/features', '/book', '/about', '/sitemap.xml', '/settings'] as $path) {
            $this->actingAs($admin)->get(self::ADMIN.$path)->assertNotFound();
        }
        $this->post(self::ADMIN.'/webhooks/razorpay')->assertNotFound();
    }

    public function test_unknown_hosts_answer_a_generic_404(): void
    {
        $this->enforce();

        foreach (['http://localhost', 'http://127.0.0.1', 'http://evil.example.com', 'http://sites.yourproduct.localhost', 'http://harya.yourproduct.localhost'] as $host) {
            foreach (['/', '/login', '/up'] as $path) {
                $response = $this->get($host.$path);
                $response->assertNotFound();
                $this->assertStringNotContainsString('Clinic', (string) $response->getContent());
            }
        }
    }

    public function test_the_health_check_answers_on_every_known_host(): void
    {
        $this->enforce();

        foreach ([self::MARKETING, self::APP, self::ADMIN] as $host) {
            $this->get($host.'/up')->assertOk();
        }
    }

    public function test_when_separation_is_off_everything_behaves_as_before(): void
    {
        $this->enforce(false);
        $this->clinicNamed('harya');

        // The plain local address: Coming soon at the root, sign-in, path sites, the platform panel and the old pages.
        $this->get('http://localhost/')->assertOk()->assertSee('Coming soon');
        $this->get('http://localhost/login')->assertOk();
        $this->get('http://localhost/harya')->assertOk()->assertSee('Harya Dental Care');
        $this->get('http://127.0.0.1:8002/harya/login')->assertOk();
        $this->actingAs($this->superAdmin())->get('http://localhost/platform/organizations')->assertOk();
        $this->actingAs($this->superAdmin())->get(self::APP.'/platform/organizations')->assertOk();   // no separation: any host
        $this->get('http://localhost/features')->assertNotFound();   // marketing pages exist only on the marketing host

        // The marketing host still has its own pages, and a clinic named like a page cannot take it over.
        $this->get(self::MARKETING.'/')->assertOk()->assertSee('Book a Demo');
        $this->clinicNamed('features');
        $this->get(self::MARKETING.'/features')->assertOk()->assertDontSee('Harya Dental Care');
    }

    public function test_each_surface_has_its_own_host_only_session_cookie(): void
    {
        $this->enforce();

        $names = [];
        foreach (['marketing' => self::MARKETING.'/book-a-demo', 'app' => self::APP.'/login', 'admin' => self::ADMIN.'/login'] as $surface => $url) {
            $cookies = $this->get($url)->assertOk()->headers->getCookies();
            $session = collect($cookies)->first(fn ($c) => str_ends_with($c->getName(), '_session'));
            $this->assertNotNull($session, "{$surface} sets a session cookie");
            $this->assertStringContainsString('_'.$surface.'_session', $session->getName());
            $this->assertNull($session->getDomain(), 'host-only: no Domain attribute');
            $names[] = $session->getName();
        }
        $this->assertCount(3, array_unique($names));
    }

    public function test_cookie_names_are_untouched_when_separation_is_off(): void
    {
        $this->enforce(false);

        $response = $this->get('http://localhost/login');
        $names = collect($response->headers->getCookies())->map->getName()->all();
        $this->assertContains(config('session.cookie'), $names);
        $this->assertStringNotContainsString('_app_session', implode(' ', $names));
    }

    public function test_a_session_from_the_app_host_does_not_sign_in_on_the_admin_host(): void
    {
        $this->enforce();
        config(['session.driver' => 'database']);   // sessions must survive between the requests below, as they do for a browser
        $owner = $this->superAdmin();

        $login = $this->post(self::APP.'/login', ['email' => $owner->email, 'password' => 'password']);
        $login->assertRedirect();
        $appCookie = collect($login->headers->getCookies())->first(fn ($c) => str_ends_with($c->getName(), '_app_session'));
        $this->assertNotNull($appCookie);
        $this->assertNull(collect($login->headers->getCookies())->first(fn ($c) => str_ends_with($c->getName(), '_admin_session')));

        $browser = fn () => $this->fresh()->withUnencryptedCookies([$appCookie->getName() => $appCookie->getValue()]);

        // Signed in on the app host: the platform owner's own cookie is recognised there...
        $this->assertStringNotContainsString('/login', (string) $browser()->get(self::APP.'/dashboard')->headers->get('Location'));
        // ...but the admin host looks for its own cookie, finds none, and asks for a sign-in.
        $browser()->get(self::ADMIN.'/platform/organizations')->assertRedirect(self::ADMIN.'/login');
        $browser()->get(self::ADMIN.'/platform/demo-requests')->assertRedirect(self::ADMIN.'/login');
    }

    /** A new request with nothing remembered in this process, as in production where each request starts clean. */
    private function fresh(): static
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app('auth')->forgetGuards();

        return $this;
    }

    public function test_signing_in_on_the_admin_host_lands_on_the_platform_panel(): void
    {
        $this->enforce();
        $owner = $this->superAdmin();

        $this->post(self::ADMIN.'/login', ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect('/platform/organizations');
    }

    public function test_private_hosts_are_not_indexed_and_the_marketing_host_is(): void
    {
        $this->enforce();

        $this->get(self::APP.'/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(self::ADMIN.'/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertNull($this->get(self::MARKETING.'/')->headers->get('X-Robots-Tag'));
    }

    public function test_generic_404_does_not_leak_what_the_other_surface_has(): void
    {
        $this->enforce();

        /** @var TestResponse $wrongSurface */
        $wrongSurface = $this->get(self::MARKETING.'/platform/organizations');
        $unknownPath = $this->get(self::MARKETING.'/no-such-page');
        $this->assertSame($unknownPath->getContent(), $wrongSurface->getContent());
    }
}
