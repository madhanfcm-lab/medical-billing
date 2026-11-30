<?php

namespace App\Http\Middleware;

use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the company website when it is served at the bare address (host separation off). A clinic's own address
 * (alpha.yourapp.com or yourapp.com/alpha) has no public pages: its root goes to that clinic's staff sign-in and every other
 * public path is a 404, so one clinic's address never shows the company website.
 */
class RootSiteGate
{
    public function __construct(private readonly TenantHost $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tenant->organization() !== null) {
            abort_unless($request->path() === '/', 404);

            return redirect()->route('login');
        }

        return $next($request);
    }
}
