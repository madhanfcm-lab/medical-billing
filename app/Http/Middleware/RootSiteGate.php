<?php

namespace App\Http\Middleware;

use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bare address is the main website, which is not built yet: it shows a Coming soon page, and the clinic website pages
 * answer only under a clinic's own address (yourapp.com/harya or harya.yourapp.com). Set ROOT_PAGE=clinic to get the old
 * behaviour back (the first clinic's website at the bare address).
 */
class RootSiteGate
{
    public function __construct(private readonly TenantHost $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tenant->organization() !== null || config('clinic.root_page') !== 'coming_soon') {
            return $next($request);
        }

        abort_unless($request->path() === '/', 404);

        return response()->view('coming-soon');
    }
}
