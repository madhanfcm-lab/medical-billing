<?php

namespace App\Http\Middleware;

use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bare address is the main website, which is not built yet: it shows a Coming soon page, and the clinic website pages
 * answer only under a clinic's own address (yourapp.com/harya or harya.yourapp.com). There is no setting that shows "the first clinic"
 * at an address that names none: such an address is Coming soon at the root and 404 everywhere else.
 */
class RootSiteGate
{
    public function __construct(private readonly TenantHost $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tenant->organization() !== null) {
            return $next($request);
        }

        abort_unless($request->path() === '/', 404);

        return response()->view('coming-soon');
    }
}
