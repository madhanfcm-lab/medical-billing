<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * A clinic's name in the path is its address: yourapp.com/harya is clinic "harya" (it goes to its sign-in), /harya/patient/login its patient portal,
 * /harya/login its sign-in. This runs before routing: it finds the clinic, strips the name from the path so the ordinary
 * routes match, and makes every generated link carry the name again (assets are not prefixed: they live at the root).
 * Words that are already the first part of a platform route (login, patients, platform, api...) are never read as a clinic.
 */
class ResolveClinicPath
{
    /** @var array<string, true>|null */
    private static ?array $platformSegments = null;

    public function __construct(private readonly TenantHost $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->forget();   // belt and braces: an earlier request in the same process must not leave its clinic behind

        // The product's own website (marketing host) has its own pages: a clinic named /features must not take them over.
        if (! config('clinic.path_sites') || $request->attributes->get('host_surface') === 'marketing') {
            return $next($request);
        }

        $path = trim($request->decodedPath(), '/');
        if ($path === '') {
            return $next($request);
        }

        [$slug, $rest] = array_pad(explode('/', $path, 2), 2, '');
        if (! preg_match('/^[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?$/', $slug) || isset($this->platformSegments()[$slug])) {
            return $next($request);
        }

        $org = Organization::query()->where('subdomain', $slug)->first();
        if (! $org) {
            return $next($request);
        }

        $this->tenant->set($org);
        $this->tenant->setPathSlug($slug);
        $origin = $request->getSchemeAndHttpHost().$request->getBaseUrl();
        URL::forceRootUrl($origin.'/'.$slug);
        URL::useAssetOrigin($origin);

        $query = $request->getQueryString();
        $server = $request->server->all();
        $server['REQUEST_URI'] = $request->getBaseUrl().'/'.$rest.($query !== null && $query !== '' ? '?'.$query : '');
        unset($server['PATH_INFO']);

        $stripped = $request->duplicate(null, null, null, null, null, $server);
        $stripped->attributes->set('clinic_path', $slug);

        return $next($stripped);
    }

    /** After the response: the next request in the same process (tests, queue workers, Octane) starts clean. */
    public function terminate(Request $request, Response $response): void
    {
        $this->forget();
    }

    private function forget(): void
    {
        if ($this->tenant->pathSlug() !== null) {
            $this->tenant->set(null);
            $this->tenant->setPathSlug(null);
            URL::forceRootUrl(null);
            URL::useAssetOrigin(null);
        }
    }

    /** The first fixed word of every route the platform itself serves. */
    private function platformSegments(): array
    {
        if (self::$platformSegments === null || app()->runningUnitTests()) {
            $set = [];
            foreach (Route::getRoutes() as $route) {
                $first = explode('/', trim($route->uri(), '/'))[0];
                if ($first !== '' && ! str_starts_with($first, '{')) {
                    $set[$first] = true;
                }
            }
            self::$platformSegments = $set;
        }

        return self::$platformSegments;
    }
}
