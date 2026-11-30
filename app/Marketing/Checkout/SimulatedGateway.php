<?php

namespace App\Marketing\Checkout;

use App\Models\MarketingPlan;
use Illuminate\Support\Str;

/** A demonstration gateway: pure functions over plain arrays kept in the visitor's session. No money, no keys, no records. */
class SimulatedGateway implements CheckoutGateway
{
    public function begin(MarketingPlan $plan): array
    {
        return [
            'reference' => 'DEMO-'.strtoupper(Str::random(10)),
            'plan' => $plan->slug, 'plan_name' => $plan->name, 'amount' => (int) $plan->demo_amount, 'currency' => 'INR', 'simulated' => true,
        ];
    }

    public function complete(array $checkout, string $outcome): array
    {
        $ok = $outcome === 'success';

        return $checkout + [
            'outcome' => $ok ? 'success' : 'failure',
            'message' => $ok ? 'Simulated payment successful.' : 'Simulated payment failed.',
            'paid' => false,   // always false: nothing was charged
            'completed_at' => now()->toDateTimeString(),
        ];
    }
}
