<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Baseline security headers on every response, and the CSP source lists matching what the views really load. */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function assertBaseline($response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    private function staff(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $org = Organization::create(['name' => 'Harya Dental Care', 'max_branches' => 2, 'is_active' => true]);
        $branch = new Branch(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
        $user = User::factory()->create(['organization_id' => $org->id])->assignRole('admin');
        $user->branches()->sync([$branch->id]);

        return $user;
    }

    public function test_login_page_has_the_headers(): void
    {
        $this->assertBaseline($this->get('/login'));
    }

    public function test_coming_soon_page_has_the_headers(): void
    {
        $this->assertBaseline($this->get('/')->assertOk());
    }

    public function test_staff_page_has_the_headers(): void
    {
        $this->assertBaseline($this->actingAs($this->staff())->get('/dashboard')->assertOk());
    }

    public function test_portal_login_has_the_headers(): void
    {
        $org = Organization::create(['name' => 'Alpha Dental', 'max_branches' => 1, 'is_active' => true]);
        $org->forceFill(['subdomain' => 'alpha'])->save();

        $this->assertBaseline($this->get('/alpha/patient/login')->assertOk());
    }

    public function test_api_json_response_has_the_headers(): void
    {
        $r = $this->getJson('/api/v1/patients')->assertUnauthorized();
        $this->assertBaseline($r);
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));
    }

    public function test_not_found_page_has_the_headers(): void
    {
        $this->assertBaseline($this->get('/no-such-page-here')->assertNotFound());
    }

    public function test_exact_csp_shape(): void
    {
        $csp = $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertStringStartsWith("default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net", $csp);
        $this->assertStringContainsString('https://checkout.razorpay.com', $csp);
        $this->assertStringContainsString("img-src 'self' data: blob: https:", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringContainsString("form-action 'self' https://api.razorpay.com", $csp);
    }

    public function test_hsts_is_absent_in_testing_even_over_https(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_in_production_over_https_only(): void
    {
        $this->app['env'] = 'production';
        $mw = new SecurityHeaders();

        $https = $mw->apply(Request::create('https://example.test/login'), new Response('ok'));
        $this->assertSame('max-age=15552000; includeSubDomains', $https->headers->get('Strict-Transport-Security'));

        $http = $mw->apply(Request::create('http://example.test/login'), new Response('ok'));
        $this->assertFalse($http->headers->has('Strict-Transport-Security'));

        config(['security.hsts' => false]);
        $off = $mw->apply(Request::create('https://example.test/login'), new Response('ok'));
        $this->assertFalse($off->headers->has('Strict-Transport-Security'));
    }

    public function test_a_header_set_by_a_controller_is_not_overwritten(): void
    {
        Route::get('/__sec-test', fn () => response('x', 200, [
            'X-Content-Type-Options' => 'custom-nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, no-store',
        ]));

        $r = $this->get('/__sec-test');
        $r->assertHeader('X-Content-Type-Options', 'custom-nosniff');
        $r->assertHeader('Content-Security-Policy', "default-src 'none'");
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');   // the ones it did not set are still added
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
    }

    public function test_headers_can_be_switched_off(): void
    {
        config(['security.headers' => false]);
        $r = $this->get('/login');
        foreach (['X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy', 'Content-Security-Policy'] as $h) {
            $r->assertHeaderMissing($h);
        }
    }

    public function test_csp_can_be_switched_off_or_report_only(): void
    {
        config(['security.csp' => false]);
        $this->get('/login')->assertHeaderMissing('Content-Security-Policy')->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        config(['security.csp' => true, 'security.csp_report_only' => true]);
        $r = $this->get('/login');
        $r->assertHeaderMissing('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $r->headers->get('Content-Security-Policy-Report-Only'));
    }

    /** Regression: every external https host the views / public assets load from must be allowed by the CSP lists. */
    public function test_every_external_host_in_the_views_and_assets_is_allowed_by_the_csp(): void
    {
        $allowed = collect(config('security.csp_sources'))->flatten()->map(fn ($u) => parse_url($u, PHP_URL_HOST))->all();
        $ignored = ['wa.me', 'www.w3.org', 'schema.org', 'www.schema.org', 'www.sitemaps.org'];

        $files = collect([resource_path('views'), public_path('js'), public_path('css')])
            ->flatMap(fn ($d) => File::exists($d) ? File::allFiles($d) : [])
            ->filter(fn ($f) => in_array($f->getExtension(), ['php', 'js', 'css'], true));
        $this->assertGreaterThan(100, $files->count());

        $found = [];
        foreach ($files as $file) {
            $text = File::get($file->getPathname());
            $text = preg_replace('/<a\s[^>]*>/is', '', $text);   // plain navigation links are not loads
            preg_match_all('#(?:https?:)?//([a-z0-9][a-z0-9.-]*\.[a-z]{2,})(?=[/"\'\s)?]|$)#i', $text, $m);
            foreach ($m[1] as $host) {
                $host = strtolower($host);
                if (! in_array($host, $ignored, true)) {
                    $found[$host][] = $file->getFilename();
                }
            }
        }

        $this->assertNotEmpty($found);
        foreach ($found as $host => $in) {
            $this->assertContains($host, $allowed, "$host (".implode(', ', array_unique($in)).') is not allowed by config/security.php');
        }
    }
}
