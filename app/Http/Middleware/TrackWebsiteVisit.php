<?php

namespace App\Http\Middleware;

use App\Services\VisitTracker;
use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes a visit to a public website page for the Visitors page. A failure here can never break a visitor's page, and staff
 * signed in to the system are noted as staff. The visit is written when the page is built (not in terminate()): a clinic
 * named in the path (yourapp.com/harya) is routed on a copy of the request, and Laravel never calls terminate() for a route
 * it cannot find on the original request, so visits to path-based clinic sites were silently lost.
 */
class TrackWebsiteVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            if (! $request->isMethod('GET') || $response->getStatusCode() >= 400 || $request->ajax() || $request->header('Purpose') === 'prefetch' || $request->header('Sec-Purpose')) {
                return $response;
            }
            $org = app(TenantHost::class)->organization();
            if ($org === null) {
                return $response;   // not inside a clinic's own address: nothing to record, and never another clinic's counter
            }
            app(VisitTracker::class)->record($request, $org->id, (bool) $request->user());
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }
}
