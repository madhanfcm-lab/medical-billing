<?php

namespace App\Http\Middleware;

use App\Support\CarePlanAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Care plans answer 404 for a clinic that only treats teeth (it has dental plans instead), as if the address did not exist. */
class EnsureCarePlans
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(CarePlanAccess::available(), 404);

        return $next($request);
    }
}
