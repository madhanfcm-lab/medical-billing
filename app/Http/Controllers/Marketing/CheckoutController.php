<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Marketing\Checkout\CheckoutGateway;
use App\Models\MarketingPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The website's demonstration checkout: it stores nothing but the visitor's own session data and never touches clinic billing. */
class CheckoutController extends Controller
{
    public function __construct(private readonly CheckoutGateway $gateway) {}

    public function show(Request $request): View|RedirectResponse
    {
        $plan = $this->plan((string) $request->query('plan'));
        if (! $plan) {
            return redirect()->route('marketing.pricing')->with('notice', 'Choose a plan to see the demonstration checkout.');
        }

        $checkout = $this->gateway->begin($plan);
        $request->session()->put('demo_checkout', $checkout);

        return view('marketing.checkout', ['checkout' => $checkout, 'plan' => $plan]);
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:success,failure']]);
        $checkout = $request->session()->get('demo_checkout');
        if (! is_array($checkout)) {
            return redirect()->route('marketing.pricing')->with('notice', 'That demonstration checkout has expired. Please start again.');
        }

        $request->session()->forget('demo_checkout');
        $request->session()->flash('demo_result', $this->gateway->complete($checkout, $data['outcome']));

        return redirect()->route('marketing.checkout.result');
    }

    public function result(Request $request): View|RedirectResponse
    {
        $result = $request->session()->get('demo_result');
        if (! is_array($result)) {
            return redirect()->route('marketing.pricing');
        }
        $request->session()->keep('demo_result');

        return view('marketing.checkout-result', ['result' => $result]);
    }

    private function plan(string $slug): ?MarketingPlan
    {
        return MarketingPlan::query()->where('published', true)->where('demo_amount', '>', 0)->where('slug', $slug)->first();
    }
}
