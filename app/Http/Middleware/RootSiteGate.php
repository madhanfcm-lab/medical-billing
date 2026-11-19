<?php

namespace App\Http\Middleware;

use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bare address is the main website, which is not built yet: it shows a Coming soon page. A clinic's own address
 * (yourapp.com/alpha or alpha.yourapp.com) has no public pages in this app: its root goes to that clinic's staff sign-in.
 * There is no setting that shows "the first clinic" at an address that names none: such an address is Coming soon at the
 * root and 404 everywhere else.
 */
class RootSiteGate
{
    public function __construct(private readonly TenantHost $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tenant->organization() !== null) {
            return redirect()->route('login');
        }

        abort_unless($request->path() === '/', 404);

        return response()->view('coming-soon');
    }
}
