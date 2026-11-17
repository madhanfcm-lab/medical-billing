<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** The small part of Razorpay we use: create an order, and check that what comes back really came from Razorpay. */
class RazorpayGateway
{
    public function configured(): bool
    {
        return filled(config('clinic.razorpay.key_id')) && filled(config('clinic.razorpay.key_secret'));
    }

    public function keyId(): string
    {
        return (string) config('clinic.razorpay.key_id');
    }

    /** @param  array<string, string>  $notes @return array{id: string, amount: int} */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        $response = Http::withBasicAuth($this->keyId(), (string) config('clinic.razorpay.key_secret'))->acceptJson()
            ->post(config('clinic.razorpay.api').'/orders', ['amount' => $amountPaise, 'currency' => 'INR', 'receipt' => $receipt, 'notes' => $notes]);

        if (! $response->successful() || ! $response->json('id')) {
            throw new RuntimeException('Razorpay could not create the order: '.($response->json('error.description') ?? $response->status()));
        }

        return ['id' => $response->json('id'), 'amount' => (int) $response->json('amount')];
    }

    /** What the browser sends after paying: signature = HMAC-SHA256("order_id|payment_id", secret). */
    public function checkoutSignatureIsValid(string $orderId, string $paymentId, string $signature): bool
    {
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) config('clinic.razorpay.key_secret'));

        return hash_equals($expected, $signature);
    }

    /** What Razorpay sends to the webhook: HMAC-SHA256 of the raw body with the webhook secret. */
    public function webhookSignatureIsValid(string $body, ?string $signature): bool
    {
        $secret = (string) config('clinic.razorpay.webhook_secret');
        if ($secret === '' || ! $signature) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }
}
