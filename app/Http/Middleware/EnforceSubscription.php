<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies a customer's subscription: a reminder while paying is overdue, then read-only (look and print, add nothing)
 * once the grace days are over. Installs that never had a trial or payment on record are not affected.
 */
class EnforceSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $org = Organization::find($request->user()->organization_id);
        if (! $org) {
            return $next($request);
        }

        $state = $org->subscriptionState();
        View::share('subscription', [
            'state' => $state, 'days' => $org->daysLeft(), 'until' => $org->coveredUntil(), 'contact' => config('clinic.support_contact'),
            'isAdmin' => $request->user()->hasRole('admin'),
        ]);

        if ($state === 'readonly' && ! $request->isMethodSafe() && ! $request->routeIs('branch.switch', 'subscription.*')) {
            $message = 'Your subscription ended on '.format_date($org->coveredUntil()).'. You can still view and print everything, but nothing new can be saved until it is renewed.'
                .(config('clinic.support_contact') ? ' Contact: '.config('clinic.support_contact') : '');

            return $request->expectsJson() ? response()->json(['message' => $message], 402) : back()->with('error', $message);
        }

        return $next($request);
    }
}
