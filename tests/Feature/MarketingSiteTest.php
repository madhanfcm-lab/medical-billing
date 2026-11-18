<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The product website on the marketing host: pages, configured values, hidden blanks, and no invented claims. */
class MarketingSiteTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'http://yourproduct.localhost';

    private const PAGES = ['/', '/features', '/specialties', '/pricing', '/how-it-works', '/about', '/book-a-demo', '/contact', '/faq', '/privacy-policy', '/terms-and-conditions'];

    private function blankProduct(): void
    {
        config(['product.legal_name' => '', 'product.contact_email' => '', 'product.phone' => '', 'product.address' => '', 'product.whatsapp' => '',
            'product.support_hours' => '', 'product.jurisdiction' => '', 'product.price_text' => '', 'product.website_addon_price_text' => '',
            'product.social' => ['LinkedIn' => '', 'X' => '', 'Facebook' => '', 'Instagram' => '', 'YouTube' => ''],
            'clinic.price_per_branch' => 0, 'clinic.allow_signup' => false]);
    }

    public function test_every_page_renders_with_seo_basics_and_landmarks(): void
    {
        foreach (self::PAGES as $path) {
            $r = $this->get(self::HOST.$path)->assertOk();
            $r->assertSee('<title>', false)->assertSee('rel="canonical"', false)->assertSee('property="og:title"', false)
                ->assertSee('name="description"', false)->assertSee('<main id="main"', false)->assertSee('Skip to main content')
                ->assertSee('<footer', false)->assertSee('Log in')->assertSee('Book a Demo')
                ->assertSee('http://app.yourproduct.localhost/login', false);
            $r->assertSee(self::HOST.($path === '/' ? '/' : $path), false);   // canonical
            $this->assertSame(1, substr_count((string) $r->getContent(), '<h1'), "{$path} has exactly one h1");
        }
    }

    public function test_sign_up_link_appears_only_when_signup_is_allowed(): void
    {
        config(['clinic.allow_signup' => false]);
        $this->get(self::HOST.'/')->assertDontSee('/start', false);

        config(['clinic.allow_signup' => true]);
        $this->get(self::HOST.'/')->assertSee('http://app.yourproduct.localhost/start', false)->assertSee('Sign up');
    }

    public function test_blank_configuration_is_hidden_never_printed_as_null_or_invented(): void
    {
        $this->blankProduct();

        foreach (self::PAGES as $path) {
            $html = (string) $this->get(self::HOST.$path)->getContent();
            $this->assertStringNotContainsStringIgnoringCase('null', strip_tags(preg_replace('/<script.*?<\/script>|<style.*?<\/style>/s', '', $html)), "{$path} prints null");
            $this->assertStringNotContainsString('mailto:"', $html);
            $this->assertStringNotContainsString('tel:"', $html);
        }
        $contact = $this->get(self::HOST.'/contact');
        $contact->assertSee('Contact details have not been published yet')->assertDontSee('Phone')->assertDontSee('WhatsApp')->assertDontSee('Support hours');
        $this->get(self::HOST.'/pricing')->assertSee('Contact us')->assertSee('Available separately')->assertDontSee('free trial');
    }

    public function test_configured_values_are_shown(): void
    {
        config(['product.name' => 'Acme Clinic Suite', 'product.legal_name' => 'Acme Software Pvt Ltd', 'product.contact_email' => 'hello@acme.example',
            'product.phone' => '+91 90000 00000', 'product.whatsapp' => '+91 90000 00001', 'product.address' => '1 Test Road', 'product.support_hours' => 'Mon-Fri 10-6',
            'product.jurisdiction' => 'Courts at Chennai', 'product.social' => ['LinkedIn' => 'https://linkedin.example/acme', 'X' => 'javascript:alert(1)', 'Facebook' => '', 'Instagram' => '', 'YouTube' => ''],
            'product.legal_reviewed' => true]);

        $this->get(self::HOST.'/')->assertSee('Acme Clinic Suite')->assertSee('Acme Software Pvt Ltd')->assertSee('https://linkedin.example/acme', false)->assertDontSee('javascript:', false);
        $this->get(self::HOST.'/contact')->assertSee('hello@acme.example')->assertSee('+91 90000 00000')->assertSee('wa.me/919000000001', false)->assertSee('1 Test Road')->assertSee('Mon-Fri 10-6');
        $this->get(self::HOST.'/privacy-policy')->assertSee('Acme Software Pvt Ltd')->assertSee('Courts at Chennai')->assertDontSee('Draft for review');
        $this->get(self::HOST.'/terms-and-conditions')->assertSee('hello@acme.example')->assertDontSee('Draft for review');
    }

    public function test_legal_pages_carry_the_draft_notice_until_reviewed(): void
    {
        $this->blankProduct();
        config(['product.legal_reviewed' => false]);

        foreach (['/privacy-policy', '/terms-and-conditions'] as $path) {
            $this->get(self::HOST.$path)->assertSee('Draft for review. Not legal advice.')->assertSee('to be configured');
        }
    }

    public function test_pricing_uses_configuration_only(): void
    {
        $this->blankProduct();
        config(['clinic.price_per_branch' => 1499, 'clinic.trial_days' => 14, 'clinic.allow_signup' => true]);
        $this->get(self::HOST.'/pricing')->assertSee('₹1,499')->assertSee('per branch, per month')->assertSee('14-day free trial');

        config(['clinic.price_per_branch' => 999.5, 'clinic.allow_signup' => false]);
        $this->get(self::HOST.'/pricing')->assertSee('₹999.50')->assertDontSee('free trial');

        config(['product.price_text' => 'From Rs 500 per branch', 'product.website_addon_price_text' => 'Rs 200 per month']);
        $this->get(self::HOST.'/pricing')->assertSee('From Rs 500 per branch')->assertSee('Rs 200 per month')->assertDontSee('Available separately');
    }

    public function test_specialties_page_lists_the_registry_with_honest_levels(): void
    {
        $r = $this->get(self::HOST.'/specialties')->assertOk()->assertSee('not a hospital management system');
        foreach (config('specialties.registry') as $row) {
            $r->assertSee($row['label'])->assertSee($row['level']);
        }
    }

    public function test_features_and_faq_state_what_the_product_does(): void
    {
        $this->get(self::HOST.'/features')->assertSee('Appointments and calendar')->assertSee('moving average')->assertSee('Subscriptions with Razorpay')->assertSee('REST API')->assertSee('Patient portal');
        $this->get(self::HOST.'/faq')->assertSee('hospital management system');
    }

    public function test_no_fabricated_claims_appear_anywhere(): void
    {
        $this->blankProduct();
        foreach (self::PAGES as $path) {
            $text = strip_tags((string) $this->get(self::HOST.$path)->getContent());
            foreach (['testimonial', 'certified', 'HIPAA', 'ISO 27001', 'award', 'trusted by', 'customers worldwide', '500+', '1000+'] as $claim) {
                $this->assertStringNotContainsStringIgnoringCase($claim, $text, "{$path} must not claim '{$claim}'");
            }
        }
    }

    public function test_sitemap_and_robots_are_for_the_marketing_host(): void
    {
        $sitemap = $this->get(self::HOST.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml');
        foreach (['', '/features', '/pricing', '/book-a-demo', '/privacy-policy'] as $path) {
            $sitemap->assertSee('<loc>'.self::HOST.$path.'</loc>', false);
        }
        $sitemap->assertDontSee('/login')->assertDontSee('/platform');

        $this->get(self::HOST.'/robots.txt')->assertOk()->assertSee('Allow: /')->assertSee('Sitemap: '.self::HOST.'/sitemap.xml', false);
    }

    public function test_the_marketing_pages_are_not_marked_noindex(): void
    {
        $this->assertNull($this->get(self::HOST.'/')->headers->get('X-Robots-Tag'));
        $this->get('http://localhost/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_pages_ship_the_theme_toggle_and_stylesheet(): void
    {
        $this->get(self::HOST.'/')->assertSee('id="themeToggle"', false)->assertSee('css/marketing.css', false)->assertSee('prefers-color-scheme', false)->assertSee('js/marketing.js', false);
        $this->assertFileExists(public_path('css/marketing.css'));
        $this->assertFileExists(public_path('js/marketing.js'));
    }
}
