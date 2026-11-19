<?php

namespace App\Http\Controllers;

use App\Services\OnlineSubscriptionService;
use App\Services\RazorpayGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Razorpay tells us a payment succeeded even if the customer closed the browser before it finished. */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayGateway $gateway, OnlineSubscriptionService $online): Response
    {
        if (! $gateway->webhookSignatureIsValid($request->getContent(), $request->header('X-Razorpay-Signature'))) {
            return response('Invalid signature', 400);
        }

        $event = $request->json('event');
        $payment = $request->json('payload.payment.entity');

        if (in_array($event, ['payment.captured', 'order.paid'], true) && ($orderId = $payment['order_id'] ?? $request->json('payload.order.entity.id')) && ($paymentId = $payment['id'] ?? null)) {
            $online->complete($orderId, $paymentId, ['amount' => $payment['amount'] ?? null, 'currency' => $payment['currency'] ?? null]);
        }

        return response('ok');
    }
}
