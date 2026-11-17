<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\SubscriptionOrder;
use App\Services\OnlineSubscriptionService;
use App\Services\RazorpayGateway;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The clinic's own view of its subscription: what it costs, until when it is paid, how to pay, and its invoices. */
class SubscriptionController extends Controller
{
    public function show(Request $request, RazorpayGateway $gateway): View
    {
        $org = Organization::findOrFail($request->user()->organization_id);

        return view('subscription.show', [
            'org' => $org, 'state' => $org->subscriptionState(), 'days' => $org->daysLeft(), 'branches' => $org->activeBranchCount(),
            'payments' => $org->payments()->limit(50)->get(),
            'online' => $gateway->configured() && to_paise($org->monthlyAmount()) > 0,
            'choices' => collect(OnlineSubscriptionService::MONTH_CHOICES)->mapWithKeys(fn ($m) => [$m => from_paise(to_paise($org->monthlyAmount()) * $m)])->all(),
            'instructions' => config('clinic.platform.payment_instructions'), 'contact' => config('clinic.support_contact'),
            'keyId' => $gateway->keyId(),
        ]);
    }

    /** Start paying online: returns what the Razorpay window needs. */
    public function pay(Request $request, OnlineSubscriptionService $online): JsonResponse
    {
        $request->validate(['months' => ['required', 'integer']]);
        $org = Organization::findOrFail($request->user()->organization_id);

        try {
            $order = $online->start($org, $request->integer('months'));
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        } catch (\RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'The payment window could not be opened. Please try again, or pay us directly.'], 502);
        }

        return response()->json([
            'key' => config('clinic.razorpay.key_id'), 'order_id' => $order->gateway_order_id, 'amount' => to_paise($order->amount),
            'name' => config('clinic.platform.name'), 'description' => "{$order->months}-month subscription for {$org->name}",
            'prefill' => ['name' => $request->user()->name, 'email' => $request->user()->email, 'contact' => $request->user()->phone],
        ]);
    }

    /** The browser reports a finished payment. Its signature proves it came from Razorpay and was not made up. */
    public function verify(Request $request, RazorpayGateway $gateway, OnlineSubscriptionService $online): JsonResponse
    {
        $data = $request->validate(['razorpay_order_id' => ['required', 'string'], 'razorpay_payment_id' => ['required', 'string'], 'razorpay_signature' => ['required', 'string']]);

        if (! $gateway->checkoutSignatureIsValid($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            return response()->json(['message' => 'The payment could not be verified. If money was taken, contact us and we will sort it out.'], 422);
        }

        // only the clinic that started the order can finish it
        abort_unless(SubscriptionOrder::where('gateway_order_id', $data['razorpay_order_id'])->where('organization_id', $request->user()->organization_id)->exists(), 404);
        $online->complete($data['razorpay_order_id'], $data['razorpay_payment_id']);

        return response()->json(['message' => 'Payment received. Thank you!', 'redirect' => route('subscription.show')]);
    }

    /** An invoice page, for the platform owner (any customer) or the clinic's own admin (theirs only). */
    public function invoice(Request $request, OrganizationPayment $payment, bool $pdf = false): View|Response
    {
        $user = $request->user();
        abort_unless($user->is_super_admin || ($user->can('settings.manage') && $user->organization_id === $payment->organization_id), 403);
        $payment->load('organization');

        $data = ['payment' => $payment, 'pdf' => $pdf, 'pdfUrl' => route('subscription.invoice.pdf', $payment)];

        return $pdf
            ? Pdf::loadView('subscription.invoice', $data)->setPaper('a4')->download($payment->invoice_number.'.pdf')
            : view('subscription.invoice', $data);
    }

    public function invoicePdf(Request $request, OrganizationPayment $payment): Response|View
    {
        return $this->invoice($request, $payment, true);
    }
}
