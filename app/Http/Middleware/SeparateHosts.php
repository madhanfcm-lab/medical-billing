<?php

namespace App\Http\Middleware;

use App\Support\Hosts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Keeps the three surfaces apart (docs/CONTRACTS.md section 1). Runs first, before sessions and before the clinic path
 * is read. With HOST_SEPARATION off it only notes which surface the host is (nothing else changes). With it on:
 * unknown hosts and routes that belong to another surface answer a plain, generic 404, and each surface gets its own
 * host-only session cookie name, so a sign-in on one host never counts on another.
 */
class SeparateHosts
{
    public function handle(Request $request, Closure $next): Response
    {
        $surface = Hosts::surfaceOf($request->getHost());
        $request->attributes->set('host_surface', $surface);

        if (! Hosts::enforced()) {
            return $next($request);
        }

        if ($surface === null) {
            return $this->notFound();
        }

        $route = $this->matchedRoute($request);
        if ($route === null || ! $this->allowed($surface, $route)) {
            return $this->notFound();
        }

        // Before the session starts: its own cookie name per surface, host-only (no Domain attribute).
        $cookie = Str::slug((string) config('app.name', 'app')).'_'.$surface.'_session';
        config(['session.cookie' => $cookie, 'session.domain' => null]);
        // A session store built earlier in this process (tests, Octane) keeps the name it was made with.
        app('session')->driver()->setName($cookie);

        return $next($request);
    }

    private function matchedRoute(Request $request): ?Route
    {
        try {
            return app('router')->getRoutes()->match($request);
        } catch (HttpExceptionInterface) {
            return null;   // not found, or a wrong method: never reveal that the path exists somewhere else
        }
    }

    private function allowed(string $surface, Route $route): bool
    {
        $name = (string) $route->getName();
        $uri = $route->uri();

        if ($uri === 'up') {
            return true;   // health check
        }

        return match ($surface) {
            Hosts::MARKETING => str_starts_with($name, 'marketing.'),
            Hosts::ADMIN => str_starts_with($name, 'platform.') || str_starts_with($name, 'brand.') || in_array($uri, ['login', 'logout'], true),
            Hosts::APP => ! (str_starts_with($name, 'platform.') || str_starts_with($name, 'marketing.') || $this->isLegacyPublicSite($name)),
            default => false,
        };
    }

    /** The old public clinic website (home, /about, /book...): kept in the code for now, served on no host while separation is on. */
    private function isLegacyPublicSite(string $name): bool
    {
        return $name === 'home'
            || ($name !== 'site.media' && str_starts_with($name, 'site.'))
            || str_starts_with($name, 'public.');
    }

    private function notFound(): Response
    {
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="robots" content="noindex, nofollow"><title>404 Not Found</title></head>'
            .'<body style="font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0">'
            .'<main style="text-align:center"><h1>404</h1><p>Not found.</p></main></body></html>';

        return response($html, 404, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
