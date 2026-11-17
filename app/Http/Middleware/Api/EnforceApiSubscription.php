<?php

namespace App\Http\Middleware\Api;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Same rule as the web's EnforceSubscription: once a clinic's subscription has lapsed beyond the grace days it is
 * read-only. Reads (GET/HEAD/OPTIONS) still work; anything that saves is refused with 402. Signing out stays possible.
 */
class EnforceApiSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $org = Organization::find($request->user()->organization_id);

        if ($org && $org->subscriptionState() === 'readonly' && ! $request->isMethodSafe() && ! $request->routeIs('api.v1.auth.logout', 'api.v1.auth.logout-all')) {
            $message = 'Your subscription ended on '.format_date($org->coveredUntil()).'. You can still view everything, but nothing new can be saved until it is renewed.'
                .(config('clinic.support_contact') ? ' Contact: '.config('clinic.support_contact') : '');

            return response()->json(['message' => $message], 402);
        }

        return $next($request);
    }
}
