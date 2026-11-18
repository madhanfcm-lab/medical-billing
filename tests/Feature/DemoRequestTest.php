<?php

namespace Tests\Feature;

use App\Mail\DemoRequestReceived;
use App\Models\DemoRequest;
use App\Models\User;
use App\Services\DemoRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DemoRequestTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'http://yourproduct.localhost';

    /** @return array<string, mixed> */
    private function valid(array $override = []): array
    {
        return array_merge(['name' => 'Asha Rao', 'clinic_name' => 'Rao Dental', 'email' => 'asha@example.com', 'phone' => '+91 98765 43210', 'specialty' => 'dental', 'branches' => 2, 'message' => 'We have two branches.', 'company_website' => ''], $override);
    }

    public function test_the_form_renders_with_labels_and_every_specialty(): void
    {
        $r = $this->get(self::HOST.'/book-a-demo')->assertOk();
        foreach (['name', 'clinic_name', 'email', 'phone', 'specialty', 'branches', 'message'] as $field) {
            $r->assertSee('for="'.$field.'"', false)->assertSee('name="'.$field.'"', false);
        }
        foreach (config('specialties.registry') as $row) {
            $r->assertSee($row['label']);
        }
    }

    public function test_a_valid_request_is_saved_and_the_configured_address_is_told(): void
    {
        Mail::fake();
        config(['product.demo_email' => 'sales@product.example']);

        $this->post(self::HOST.'/book-a-demo', $this->valid())->assertRedirect(self::HOST.'/book-a-demo')->assertSessionHas('demo_sent');

        $demo = DemoRequest::query()->firstOrFail();
        $this->assertSame('Rao Dental', $demo->clinic_name);
        $this->assertSame('dental', $demo->specialty);
        $this->assertSame(2, $demo->branches);
        $this->assertNotNull($demo->notified_at);
        Mail::assertSent(DemoRequestReceived::class, fn ($m) => $m->hasTo('sales@product.example') && $m->hasReplyTo('asha@example.com'));

        $this->followingRedirects()->post(self::HOST.'/book-a-demo', $this->valid(['email' => 'b@example.com']))->assertSee('Thank you, we have your request');
    }

    public function test_without_a_configured_address_it_is_saved_and_nothing_is_mailed(): void
    {
        Mail::fake();
        config(['product.demo_email' => '']);

        $this->post(self::HOST.'/book-a-demo', $this->valid())->assertSessionHas('demo_sent');

        $this->assertSame(1, DemoRequest::count());
        $this->assertNull(DemoRequest::first()->notified_at);
        Mail::assertNothingSent();
    }

    public function test_a_mail_failure_never_loses_the_request(): void
    {
        config(['product.demo_email' => 'sales@product.example', 'mail.default' => 'failing', 'mail.mailers.failing' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        Mail::swap(app('mail.manager'));
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail server down'));

        $this->post(self::HOST.'/book-a-demo', $this->valid())->assertRedirect()->assertSessionHas('demo_sent');

        $demo = DemoRequest::query()->firstOrFail();
        $this->assertNull($demo->notified_at);
        $this->assertSame('asha@example.com', $demo->email);
    }

    public function test_validation_failures_are_reported_and_nothing_is_stored(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);   // seven attempts in a row; the limit has its own test
        $cases = [
            'name' => ['name' => ''], 'clinic_name' => ['clinic_name' => ''], 'email' => ['email' => 'not-an-email'],
            'phone' => ['phone' => '<script>'], 'specialty' => ['specialty' => 'astrology'], 'branches' => ['branches' => 0],
            'message' => ['message' => str_repeat('x', 2001)],
        ];
        foreach ($cases as $field => $bad) {
            $this->from(self::HOST.'/book-a-demo')->post(self::HOST.'/book-a-demo', $this->valid($bad))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, DemoRequest::count());

        $this->followingRedirects()->from(self::HOST.'/book-a-demo')->post(self::HOST.'/book-a-demo', $this->valid(['email' => 'nope']))
            ->assertSee('Please fix the highlighted fields')->assertSee('value="Rao Dental"', false);
    }

    public function test_optional_fields_may_be_left_out(): void
    {
        $this->post(self::HOST.'/book-a-demo', ['name' => 'A', 'clinic_name' => 'B', 'email' => 'a@example.com'])->assertSessionHasNoErrors();
        $this->assertSame(1, DemoRequest::count());
    }

    public function test_the_honeypot_looks_like_success_but_stores_nothing(): void
    {
        Mail::fake();
        config(['product.demo_email' => 'sales@product.example']);

        $this->post(self::HOST.'/book-a-demo', $this->valid(['company_website' => 'http://spam.example']))->assertRedirect()->assertSessionHas('demo_sent');

        $this->assertSame(0, DemoRequest::count());
        Mail::assertNothingSent();
    }

    public function test_the_form_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(self::HOST.'/book-a-demo', $this->valid(['email' => "p{$i}@example.com"]))->assertRedirect();
        }
        $this->post(self::HOST.'/book-a-demo', $this->valid(['email' => 'p6@example.com']))->assertStatus(429);
        $this->assertSame(5, DemoRequest::count());
    }

    public function test_the_form_carries_a_csrf_token(): void
    {
        $this->withMiddleware();
        // Laravel's test kernel skips CSRF verification for the testing environment; assert that the form carries the token.
        $this->get(self::HOST.'/book-a-demo')->assertSee('name="_token"', false);
    }

    public function test_a_failure_to_save_is_reported_honestly(): void
    {
        config(['product.contact_email' => 'help@product.example']);
        $this->mock(DemoRequestService::class, fn ($m) => $m->shouldReceive('submit')->andThrow(new \RuntimeException('db down')));

        $this->followingRedirects()->from(self::HOST.'/book-a-demo')->post(self::HOST.'/book-a-demo', $this->valid())
            ->assertSee('We could not save your request')->assertSee('help@product.example')->assertDontSee('Thank you, we have your request');
    }

    public function test_the_platform_owner_sees_demo_requests_and_others_do_not(): void
    {
        DemoRequest::create(['name' => 'Asha Rao', 'clinic_name' => 'Rao Dental <b>', 'email' => 'asha@example.com', 'specialty' => 'dental', 'branches' => 3, 'message' => 'Hello there']);
        $admin = 'http://admin.yourproduct.localhost';

        $this->get($admin.'/platform/demo-requests')->assertRedirect();                                       // guest
        $this->actingAs(User::factory()->create())->get($admin.'/platform/demo-requests')->assertForbidden();   // an ordinary clinic user

        $owner = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($owner)->get($admin.'/platform/demo-requests')->assertOk()
            ->assertSee('Asha Rao')->assertSee('Rao Dental &lt;b&gt;', false)->assertSee('Dental')->assertSee('Hello there')->assertSee('Saved only')
            ->assertDontSee('Rao Dental <b>', false);
    }

    public function test_an_empty_list_says_so(): void
    {
        $owner = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($owner)->get('http://admin.yourproduct.localhost/platform/demo-requests')->assertOk()->assertSee('No demo requests yet.');
    }
}
