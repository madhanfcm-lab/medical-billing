<?php

namespace App\Http\Middleware;

use App\Services\VisitTracker;
use App\Services\WebsiteContent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes a visit to a public website page for the Visitors page. It runs after the page has been sent, so it never slows
 * the page down, and a failure here can never break a visitor's page. Staff signed in to the system are not counted.
 */
class TrackWebsiteVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (! $request->isMethod('GET') || $response->getStatusCode() >= 400 || $request->ajax() || $request->header('Purpose') === 'prefetch' || $request->header('Sec-Purpose')) {
                return;
            }
            app(VisitTracker::class)->record($request, (new WebsiteContent)->organizationId(), (bool) $request->user());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
