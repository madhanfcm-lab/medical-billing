<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With a base domain set (BASE_DOMAIN=yourapp.com), alpha.yourapp.com is clinic "alpha": its login page shows its own
 * name and logo, and only its own people can sign in there. The bare domain stays the neutral front door.
 */
class ResolveTenantHost
{
    public function __construct(private readonly TenantHost $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $base = strtolower((string) config('clinic.base_domain'));
        // A clinic named in the path (yourapp.com/alpha) was already found before routing; do not forget it.
        if (! $request->attributes->has('clinic_path')) {
            $this->tenant->set(null);
        }

        if ($base !== '') {
            $host = strtolower($request->getHost());
            if ($host !== $base && $host !== 'www.'.$base && str_ends_with($host, '.'.$base)) {
                $sub = substr($host, 0, -strlen('.'.$base));
                $org = Organization::query()->where('subdomain', $sub)->first();
                abort_unless($org, 404, 'There is no clinic at this address.');
                $this->tenant->set($org);
            }
        }

        return $next($request);
    }
}
