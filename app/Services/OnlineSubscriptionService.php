<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\SubscriptionOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Pay the subscription online: start an order, then turn it into a recorded payment once Razorpay confirms it. */
class OnlineSubscriptionService
{
    public const MONTH_CHOICES = [1, 3, 6, 12];

    public function __construct(private readonly RazorpayGateway $gateway, private readonly SubscriptionService $subscriptions) {}

    public function start(Organization $org, int $months): SubscriptionOrder
    {
        if (! $this->gateway->configured()) {
            throw ValidationException::withMessages(['months' => __('Online payment is not set up. Please pay us directly and we will record it.')]);
        }
        if (! in_array($months, self::MONTH_CHOICES, true)) {
            throw ValidationException::withMessages(['months' => __('Choose 1, 3, 6 or 12 months.')]);
        }

        $amount = from_paise(to_paise($org->monthlyAmount()) * $months);
        if (to_paise($amount) <= 0) {
            throw ValidationException::withMessages(['months' => __('Your price has not been set yet. Please contact us.')]);
        }

        $order = $this->gateway->createOrder(to_paise($amount), 'sub_'.$org->id.'_'.now()->format('ymdHis'), ['organization' => (string) $org->id, 'months' => (string) $months]);

        return SubscriptionOrder::create([
            'organization_id' => $org->id, 'gateway_order_id' => $order['id'], 'months' => $months, 'amount' => $amount, 'created_by' => auth()->id(),
        ]);
    }

    /**
     * The gateway says this order was paid. Safe to call twice (browser and webhook both report it): the payment is recorded once.
     * Returns the order, now paid.
     */
    /**
     * @param  array{amount: mixed, currency: mixed}|null  $captured  what the gateway says it captured (webhook); when given, it must
     *                                                                 match the order's amount (paise) and INR or the order is NOT marked paid
     */
    public function complete(string $gatewayOrderId, string $gatewayPaymentId, ?array $captured = null): ?SubscriptionOrder
    {
        return DB::transaction(function () use ($gatewayOrderId, $gatewayPaymentId, $captured) {
            $order = SubscriptionOrder::query()->where('gateway_order_id', $gatewayOrderId)->lockForUpdate()->first();
            if (! $order) {
                return null;
            }
            if ($order->status === 'paid') {
                return $order;
            }

            if ($captured !== null && (! is_numeric($captured['amount'] ?? null) || (int) $captured['amount'] !== to_paise($order->amount) || strtoupper((string) ($captured['currency'] ?? '')) !== 'INR')) {
                Log::warning('Razorpay payment does not match the order; order left unpaid.', [
                    'gateway_order_id' => $gatewayOrderId, 'gateway_payment_id' => $gatewayPaymentId,
                    'expected_paise' => to_paise($order->amount), 'got_amount' => $captured['amount'] ?? null, 'got_currency' => $captured['currency'] ?? null,
                ]);

                return $order;
            }

            $payment = $this->subscriptions->recordPayment(
                $order->organization, (string) $order->amount, today(), 'online', $order->months, $gatewayPaymentId, 'Paid online', 'online', $gatewayPaymentId,
            );
            $order->update(['status' => 'paid', 'gateway_payment_id' => $gatewayPaymentId, 'organization_payment_id' => $payment->id]);

            return $order;
        });
    }
}
