<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The API only speaks JSON: whatever the client sent as Accept, errors and redirects come back as JSON, never as a login page. */
class ForceJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');   // clinic data must never sit in a shared cache
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
