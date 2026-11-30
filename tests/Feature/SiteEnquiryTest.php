<?php

namespace Tests\Feature;

use App\Mail\SiteEnquiryReceived;
use App\Marketing\Site;
use App\Models\SiteEnquiry;
use App\Services\SiteEnquiryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The four public forms save enquiries safely: validation, duplicates, robots, mail failures, rate limits. */
class SiteEnquiryTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function contact(array $o = []): array
    {
        return array_merge(['name' => 'Asha Rao', 'email' => 'Asha@Example.com', 'phone' => '+91 98765 43210', 'organization' => 'Rao Dental', 'subject' => 'Hello', 'message' => 'We would like to know more.', 'topic' => 'general', 'website_url' => ''], $o);
    }

    public function test_contact_form_saves_a_general_enquiry(): void
    {
        $this->post('/contact', $this->contact())->assertRedirect('/contact')->assertSessionHas('enquiry_sent');

        $e = SiteEnquiry::query()->firstOrFail();
        $this->assertSame('general', $e->type);
        $this->assertSame('new', $e->status);
        $this->assertSame('asha@example.com', $e->email);
        $this->assertSame('contact', $e->source);
        $this->assertSame('created', $e->events()->first()->kind);
        $this->followingRedirects()->post('/contact', $this->contact(['email' => 'b@example.com']))->assertSee('Thank you. Your message has been received.');
    }

    public function test_topic_sales_makes_a_contact_sales_enquiry(): void
    {
        $this->post('/contact', $this->contact(['topic' => 'sales']))->assertSessionHas('enquiry_sent');
        $this->assertSame('contact_sales', SiteEnquiry::first()->type);
        $this->get('/contact?topic=sales')->assertSee('<option value="sales" selected>', false);
    }

    public function test_demo_request_saves_product_branches_and_phone(): void
    {
        $this->post('/request-a-demo', ['name' => 'Ravi', 'email' => 'ravi@example.com', 'phone' => '9876543210', 'organization' => 'Ravi Clinics', 'clinic_type' => 'Dental', 'doctors' => 6, 'branches' => 4, 'message' => 'Four sites.', 'website_url' => ''])
            ->assertRedirect('/request-a-demo')->assertSessionHas('enquiry_sent');
        $e = SiteEnquiry::firstOrFail();
        $this->assertSame('demo_request', $e->type);
        $this->assertSame(4, $e->branches);
        $this->assertSame('Dental', $e->clinic_type);
        $this->assertSame(6, $e->doctors);
        $this->get('/request-a-demo')->assertSee('name="branches"', false)->assertSee('name="clinic_type"', false)->assertSee('name="doctors"', false)->assertSee('name="phone"', false);
    }

    public function test_pricing_quotation_and_product_enquiry(): void
    {
        $this->post('/pricing/request-quotation', ['name' => 'Meena', 'email' => 'm@example.com', 'organization' => 'Meena Physio', 'plan' => 'Growth', 'branches' => 2, 'website_url' => ''])->assertSessionHas('enquiry_sent');
        $q = SiteEnquiry::where('type', 'pricing_enquiry')->firstOrFail();
        $this->assertSame('Growth', $q->plan);
        $this->assertSame('Quotation request: Growth', $q->subject);

        $this->post('/products/clinic-management/enquiry', ['name' => 'Sam', 'email' => 's@example.com', 'message' => 'Does it do GST?', 'website_url' => ''])->assertRedirect('/products/clinic-management')->assertSessionHas('enquiry_sent');
        $p = SiteEnquiry::where('type', 'product_enquiry')->firstOrFail();
        $this->assertSame('Clinic Management & Billing Software', $p->product);
        $this->assertSame('product:clinic-management', $p->source);

        $this->post('/products/nothing-here/enquiry', ['name' => 'Sam', 'email' => 's@example.com', 'message' => 'Hello there', 'website_url' => ''])->assertNotFound();
    }

    public function test_notification_is_sent_when_configured_and_the_enquiry_is_saved_first(): void
    {
        Mail::fake();
        Site::save(['contact.notify_email' => 'sales@product.example']);
        $this->post('/contact', $this->contact());
        Mail::assertSent(SiteEnquiryReceived::class, fn ($m) => $m->hasTo('sales@product.example') && $m->hasReplyTo('asha@example.com'));
        $this->assertNotNull(SiteEnquiry::first()->notified_at);
    }

    public function test_without_a_notification_address_nothing_is_mailed(): void
    {
        Mail::fake();
        $this->post('/contact', $this->contact());
        Mail::assertNothingSent();
        $this->assertNull(SiteEnquiry::first()->notified_at);
    }

    public function test_a_mail_failure_never_loses_the_enquiry(): void
    {
        Site::save(['contact.notify_email' => 'sales@product.example']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail server down'));
        $this->post('/contact', $this->contact())->assertSessionHas('enquiry_sent');
        $this->assertSame(1, SiteEnquiry::count());
        $this->assertNull(SiteEnquiry::first()->notified_at);
    }

    public function test_the_same_submission_twice_is_saved_once(): void
    {
        $this->post('/contact', $this->contact())->assertSessionHas('enquiry_sent');
        $this->post('/contact', $this->contact(['email' => 'ASHA@example.com ']))->assertSessionHas('enquiry_sent');
        $this->assertSame(1, SiteEnquiry::count());

        $this->post('/contact', $this->contact(['message' => 'A different question entirely.']));
        $this->assertSame(2, SiteEnquiry::count());
    }

    public function test_validation_failures_are_reported_and_nothing_is_stored(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach ([['name' => ''], ['email' => 'nope'], ['phone' => '<script>'], ['subject' => ''], ['message' => ''], ['message' => str_repeat('x', 3001)], ['topic' => 'hack']] as $bad) {
            $this->from('/contact')->post('/contact', $this->contact($bad))->assertSessionHasErrors(array_key_first($bad));
        }
        $demo = ['name' => 'A', 'email' => 'a@example.com', 'phone' => '9999999999', 'organization' => 'Org', 'clinic_type' => 'Dental', 'doctors' => 2, 'branches' => 1];
        foreach ([['organization' => ''], ['phone' => ''], ['clinic_type' => 'Spaceship'], ['doctors' => 0], ['branches' => 0], ['branches' => 'many']] as $bad) {
            $this->post('/request-a-demo', array_merge($demo, $bad))->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(0, SiteEnquiry::count());

        $this->followingRedirects()->from('/contact')->post('/contact', $this->contact(['email' => 'nope']))->assertSee('Please check the form')->assertSee('value="Asha Rao"', false);
    }

    public function test_the_honeypot_looks_like_success_but_stores_nothing(): void
    {
        Mail::fake();
        Site::save(['contact.notify_email' => 'sales@product.example']);
        $this->post('/contact', $this->contact(['website_url' => 'http://spam.example']))->assertSessionHas('enquiry_sent');
        $this->assertSame(0, SiteEnquiry::count());
        Mail::assertNothingSent();
    }

    public function test_forms_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/contact', $this->contact(['email' => "p{$i}@example.com"]))->assertRedirect();
        }
        $this->post('/contact', $this->contact(['email' => 'p6@example.com']))->assertStatus(429);
        $this->assertSame(5, SiteEnquiry::count());
    }

    public function test_forms_carry_csrf_tokens_and_labels(): void
    {
        foreach (['/contact', '/request-a-demo', '/pricing/request-quotation', '/products/clinic-management'] as $path) {
            $html = (string) $this->get($path)->getContent();
            $this->assertStringContainsString('name="_token"', $html, $path);
            $this->assertMatchesRegularExpression('/<label for="f-name">/', $html, $path);
        }
    }

    public function test_a_failure_to_save_is_reported_honestly(): void
    {
        $this->mock(SiteEnquiryService::class, fn ($m) => $m->shouldReceive('submit')->andThrow(new \RuntimeException('db down')));
        $this->followingRedirects()->from('/contact')->post('/contact', $this->contact())->assertSee('we could not save your message')->assertDontSee('Thank you. Your message has been received.');
    }

    public function test_enquiries_are_never_public(): void
    {
        $this->post('/contact', $this->contact());
        foreach (['/website-enquiries', '/platform/website-enquiries', '/platform/website-enquiries/1', '/enquiries.json', '/api/v1/site-enquiries'] as $path) {
            $r = $this->get($path);
            $this->assertContains($r->getStatusCode(), [302, 401, 403, 404], $path);
            $this->assertStringNotContainsString('asha@example.com', (string) $r->getContent());
        }
    }
}
