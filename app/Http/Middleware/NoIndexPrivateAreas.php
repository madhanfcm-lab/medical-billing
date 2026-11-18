<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Search engines may list the public website only: the staff system, sign-in pages and platform panel are never indexed. */
class NoIndexPrivateAreas
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $name = (string) $request->route()?->getName();
        if ($name !== 'home' && ! str_starts_with($name, 'site.') && ! str_starts_with($name, 'public.') && ! str_starts_with($name, 'marketing.')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
