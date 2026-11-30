<?php

namespace Tests\Feature;

use App\Marketing\Site;
use App\Models\MarketingProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The company website at the bare address: pages, SEO, branding from one place, honest content. */
class MarketingSiteTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/about', '/products', '/products/clinic-management', '/solutions', '/pricing', '/pricing/request-quotation', '/contact', '/request-a-demo', '/faq', '/privacy-policy', '/terms-and-conditions'];

    public function test_every_page_renders_with_seo_basics_and_one_h1(): void
    {
        foreach (self::PAGES as $path) {
            $r = $this->get($path)->assertOk();
            $r->assertSee('<title>', false)->assertSee('rel="canonical"', false)->assertSee('property="og:title"', false)->assertSee('name="description"', false)
                ->assertSee('<main id="main"', false)->assertSee('Skip to main content')->assertSee('<footer', false)->assertSee('rel="icon"', false);
            $this->assertSame(1, substr_count((string) $r->getContent(), '<h1'), "{$path} has exactly one h1");
        }
    }

    public function test_the_root_is_the_website_and_not_coming_soon(): void
    {
        $this->get('/')->assertOk()->assertSee('YOUR BRAND')->assertSee('Request a Demo')->assertSee('See it in action')->assertSee('Contact Sales')->assertDontSee('Coming soon');
    }

    public function test_every_internal_link_on_every_page_works(): void
    {
        $seen = [];
        foreach (self::PAGES as $path) {
            preg_match_all('/<a [^>]*href="(http:\/\/localhost[^"#]*)(#[^"]*)?"/', (string) $this->get($path)->getContent(), $m);
            foreach ($m[1] as $url) {
                $url = html_entity_decode($url);
                if (isset($seen[$url]) || str_contains($url, '/demo-checkout')) {
                    continue;
                }
                $seen[$url] = true;
                $status = $this->get($url)->getStatusCode();
                $this->assertContains($status, [200, 301, 302], "{$path} links to {$url}: {$status}");
            }
        }
        $this->assertGreaterThan(10, count($seen));
    }

    public function test_branding_comes_from_one_place_and_changes_everywhere(): void
    {
        Site::save(['brand.name' => 'Acme Soft', 'brand.color' => '#ff0000', 'brand.accent' => '#00ff00', 'brand.glyph' => 'spark', 'contact.email' => 'hi@acme.example', 'contact.whatsapp' => '+91 90000 00001']);

        $html = (string) $this->get('/')->getContent();
        $this->assertStringContainsString('Acme Soft', $html);
        $this->assertStringContainsString('--brand: #ff0000', $html);
        $this->assertStringNotContainsString('YOUR BRAND', $html);
        $this->get('/contact')->assertSee('hi@acme.example')->assertSee('wa.me/919000000001', false);

        $icon = $this->get('/site-icon.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('#ff0000', $icon->getContent());
    }

    public function test_blank_contact_details_are_hidden_not_invented(): void
    {
        $this->get('/contact')->assertOk()->assertDontSee('tel:', false)->assertDontSee('mailto:', false)->assertDontSee('wa.me', false)->assertDontSee('Chat on WhatsApp')->assertSee('Use the form');
    }

    public function test_the_product_page_lists_the_real_capabilities_and_screenshots(): void
    {
        $r = $this->get('/products/clinic-management')->assertOk();
        foreach (['Clinic administration', 'Patient management', 'Appointments', 'Doctors', 'Electronic clinical records', 'Billing and invoicing', 'Payments', 'Inventory', 'Staff and HR', 'Reports and analytics', 'Patient portal', 'Multi-branch'] as $cap) {
            $r->assertSee($cap);
        }
        $r->assertSee('Request a Demo')->assertSee('Make an Enquiry')->assertSee('class="frame', false);
        $this->get('/products/does-not-exist')->assertNotFound();
    }

    public function test_nothing_upcoming_or_invented_is_shown(): void
    {
        foreach (array_merge(self::PAGES, ['/sitemap.xml']) as $path) {
            $text = strip_tags((string) $this->get($path)->getContent());
            foreach (['Upcoming', 'Coming soon', 'School ERP', 'Retail POS', 'HR & Payroll'] as $word) {
                $this->assertStringNotContainsStringIgnoringCase($word, $text, "{$path} must not mention '{$word}'");
            }
        }
        $this->get('/products/school-erp')->assertNotFound();
        $this->assertSame(4, \App\Models\MarketingPlan::count());   // the four starter plans, prices on request
    }

    public function test_a_product_set_to_hidden_or_upcoming_never_appears(): void
    {
        MarketingProduct::query()->where('slug', 'clinic-management')->update(['status' => 'upcoming']);
        $this->get('/products/clinic-management')->assertNotFound();
        $this->get('/products')->assertDontSee('Clinic Management & Billing Software');
        MarketingProduct::query()->where('slug', 'clinic-management')->update(['status' => 'live', 'published' => false]);
        $this->get('/products/clinic-management')->assertNotFound();
    }

    public function test_pricing_shows_the_four_plans_with_limits_and_no_online_payment(): void
    {
        $this->get('/pricing')->assertOk()->assertSee('Starter')->assertSee('Professional')->assertSee('Growth')->assertSee('Enterprise / Multi-branch')
            ->assertSee('On request')->assertSee('Discuss pricing')->assertSee('Up to 3 branches')->assertSee('Online payment is not available')
            ->assertDontSee('₹')->assertDontSee('checkout')->assertDontSee('Pay now');

        \App\Models\MarketingPlan::query()->where('slug', 'starter')->update(['price' => '₹500', 'period' => 'per month']);
        $this->get('/pricing')->assertSee('₹500');
    }

    public function test_faq_and_legal_pages(): void
    {
        $this->get('/faq')->assertSee('Is it a hospital management system?')->assertSee('<details>', false);
        $this->get('/privacy-policy')->assertSee('Draft for review. Not legal advice.')->assertSee('Information we collect');
        $this->get('/terms-and-conditions')->assertSee('Draft for review. Not legal advice.')->assertSee('does not take online payments')->assertDontSee('checkout');
    }

    public function test_no_fabricated_claims_appear_anywhere(): void
    {
        foreach (self::PAGES as $path) {
            $text = strip_tags((string) $this->get($path)->getContent());
            foreach (['testimonial', 'certified', 'HIPAA', 'ISO 27001', 'award-winning', 'trusted by', 'customers worldwide', '500+', '1000+', '99.9%', 'years of experience', 'Coming soon', 'Upcoming'] as $claim) {
                $this->assertStringNotContainsStringIgnoringCase($claim, $text, "{$path} must not claim '{$claim}'");
            }
        }
    }

    public function test_sitemap_robots_and_indexing(): void
    {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml');
        foreach (['', '/features', '/products/clinic-management', '/pricing', '/request-a-demo', '/privacy-policy'] as $path) {
            $sitemap->assertSee('<loc>http://localhost'.$path.'</loc>', false);
        }
        $sitemap->assertDontSee('/login')->assertDontSee('/platform')->assertDontSee('demo-checkout');
        $this->get('/robots.txt')->assertOk()->assertSee('Allow: /')->assertDontSee('demo-checkout')->assertSee('Sitemap: http://localhost/sitemap.xml', false);
        $this->assertNull($this->get('/')->headers->get('X-Robots-Tag'));
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_old_addresses_redirect(): void
    {
        $this->get('/book-a-demo')->assertRedirect('/request-a-demo');
        $this->get('/features')->assertOk()->assertSee('Everything a clinic does in a day');
        $this->get('/demo-checkout')->assertRedirect('/pricing/request-quotation');
        $this->get('/specialties')->assertRedirect('/solutions');
    }

    public function test_pages_ship_the_theme_toggle_mobile_nav_and_assets(): void
    {
        $this->get('/')->assertSee('id="themeToggle"', false)->assertSee('id="navToggle"', false)->assertSee('css/marketing.css', false)->assertSee('js/marketing.js', false)->assertSee('width=device-width', false);
        $this->assertFileExists(public_path('css/marketing.css'));
        $this->assertFileExists(public_path('js/marketing.js'));
    }
}
