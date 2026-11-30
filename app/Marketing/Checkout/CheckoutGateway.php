<?php

namespace App\Marketing\Checkout;

use App\Models\MarketingPlan;

/**
 * What the website's checkout needs from a payment provider. Only SimulatedGateway exists: it moves no money and touches no
 * database. To use a real provider later (Razorpay), write another class that implements this and bind it in AppServiceProvider.
 * Nothing in this namespace may touch clinic billing, invoices, payments or subscriptions.
 */
interface CheckoutGateway
{
    /** Start a checkout for a plan. @return array{reference: string, plan: string, plan_name: string, amount: int, currency: string, simulated: bool} */
    public function begin(MarketingPlan $plan): array;

    /** Finish it with an outcome ("success" or "failure"). @param array<string, mixed> $checkout @return array<string, mixed> */
    public function complete(array $checkout, string $outcome): array;
}
