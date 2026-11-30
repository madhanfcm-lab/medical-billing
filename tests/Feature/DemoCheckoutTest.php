<?php

namespace Tests\Feature;

use App\Marketing\Checkout\CheckoutGateway;
use App\Marketing\Checkout\SimulatedGateway;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The website's demonstration checkout: simulated, honest, and isolated from real billing. */
class DemoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['starter', 'Starter', '₹999', 999], ['growth', 'Growth', '₹1,999', 1999], ['enterprise', 'Enterprise', 'Custom', 0]] as $i => [$slug, $name, $price, $amt]) {
            \App\Models\MarketingPlan::create(['slug' => $slug, 'name' => $name, 'price' => $price, 'demo_amount' => $amt, 'features' => [], 'published' => true, 'sort' => $i]);
        }
    }

    public function test_the_checkout_shows_the_plan_sample_amount_and_demo_messaging(): void
    {
        $this->get('/demo-checkout?plan=growth')->assertOk()->assertSee('DEMONSTRATION ONLY')->assertSee('Growth')->assertSee('₹1,999')->assertSee('Simulate successful payment')->assertSee('Simulate failed payment')
            ->assertSee('No card or bank details are asked for')->assertSee('noindex', false);
    }

    public function test_an_unknown_or_unpriced_plan_goes_back_to_pricing(): void
    {
        $this->get('/demo-checkout')->assertRedirect('/pricing');
        $this->get('/demo-checkout?plan=nope')->assertRedirect('/pricing');
        $this->get('/demo-checkout?plan=enterprise')->assertRedirect('/pricing');   // "Custom": no demo amount
    }

    public function test_simulated_success_and_failure_say_no_payment_occurred(): void
    {
        $this->get('/demo-checkout?plan=starter');
        $ok = $this->followingRedirects()->post('/demo-checkout', ['outcome' => 'success'])->assertOk();
        $ok->assertSee('Simulated payment successful')->assertSee('no actual payment occurred')->assertSee('No money was charged')->assertSee('DEMO-');

        $this->get('/demo-checkout?plan=starter');
        $bad = $this->followingRedirects()->post('/demo-checkout', ['outcome' => 'failure'])->assertOk();
        $bad->assertSee('Simulated payment failed')->assertSee('no actual payment occurred')->assertSee('Try again');
    }

    public function test_bad_outcomes_and_expired_sessions_are_handled(): void
    {
        $this->post('/demo-checkout', ['outcome' => 'success'])->assertRedirect('/pricing');   // nothing started
        $this->get('/demo-checkout?plan=starter');
        $this->post('/demo-checkout', ['outcome' => 'hack'])->assertSessionHasErrors('outcome');
        $this->get('/demo-checkout/result')->assertRedirect('/pricing');
    }

    public function test_the_checkout_changes_no_real_billing_data(): void
    {
        $tables = ['invoices', 'payments', 'organizations', 'subscription_payments', 'patients', 'users', 'marketing_enquiries'];
        $before = collect($tables)->filter(fn ($t) => \Schema::hasTable($t))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);
        $orgBefore = Organization::query()->get()->map->getAttributes()->all();

        $this->get('/demo-checkout?plan=growth');
        $this->post('/demo-checkout', ['outcome' => 'success']);
        $this->get('/demo-checkout?plan=growth');
        $this->post('/demo-checkout', ['outcome' => 'failure']);

        foreach ($before as $t => $n) {
            $this->assertSame($n, DB::table($t)->count(), "{$t} must not change");
        }
        $this->assertSame($orgBefore, Organization::query()->get()->map->getAttributes()->all());
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    public function test_the_checkout_code_touches_no_clinic_billing_classes(): void
    {
        foreach (glob(app_path('Marketing/Checkout/*.php')) as $file) {
            $src = file_get_contents($file);
            foreach (['Invoice', 'Payment', 'Subscription', 'Razorpay', 'Organization', 'DB::'] as $word) {
                $this->assertStringNotContainsString("Models\\{$word}", $src, basename($file));
                $this->assertStringNotContainsString('DB::', $src, basename($file));
            }
        }
        $this->assertInstanceOf(SimulatedGateway::class, app(CheckoutGateway::class));
    }

    public function test_simulated_result_is_never_marked_paid(): void
    {
        $g = new SimulatedGateway;
        $plan = \App\Models\MarketingPlan::where('slug', 'growth')->first();
        $r = $g->complete($g->begin($plan), 'success');
        $this->assertFalse($r['paid']);
        $this->assertTrue($r['simulated']);
    }
}
