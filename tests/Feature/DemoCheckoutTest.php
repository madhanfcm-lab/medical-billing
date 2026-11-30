<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The website once had a simulated "demo checkout". The website takes no online payment of any kind, so the checkout is no longer
 * routed: its old addresses lead to the quotation form, and nothing on the public site offers to pay.
 */
class DemoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_checkout_addresses_lead_to_the_quotation_form(): void
    {
        $this->get('/demo-checkout?plan=starter')->assertRedirect('/pricing/request-quotation')->assertStatus(301);
        $this->get('/demo-checkout/result?outcome=success')->assertRedirect('/pricing/request-quotation');
        $this->post('/demo-checkout', ['plan' => 'starter'])->assertRedirect('/pricing/request-quotation');   // a submission is never processed
    }

    public function test_no_public_page_offers_a_payment_and_nothing_is_billed(): void
    {
        foreach (['/', '/pricing', '/pricing/request-quotation', '/features', '/solutions'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('demo checkout', false)->assertDontSee('Pay now')->assertDontSee('Try the demo');
        }
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }
}
