<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds baseline browser security headers to every response (web, API, errors). A header that a
 * controller already set (e.g. attachment downloads) is never overwritten. See config/security.php.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        return $this->apply($request, $next($request));
    }

    public function apply(Request $request, Response $response): Response
    {
        if (! config('security.headers', true)) {
            return $response;
        }

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        if (config('security.csp', true)) {
            $name = config('security.csp_report_only', false) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers[$name] = $this->policy();
        }

        // HSTS only on HTTPS in production: never on local/testing or plain HTTP.
        if (config('security.hsts', true) && app()->environment('production') && $request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age='.(int) config('security.hsts_max_age', 15552000).'; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    public function policy(): string
    {
        $s = fn (string $k): array => (array) config("security.csp_sources.$k", []);
        $join = fn (array $parts): string => implode(' ', array_filter($parts));

        return implode('; ', [
            "default-src 'self'",
            // 'unsafe-inline' is required today (inline scripts/handlers/styles in the views); see config/security.php.
            $join(["script-src 'self' 'unsafe-inline'", ...$s('script')]),
            $join(["style-src 'self' 'unsafe-inline'", ...$s('style')]),
            $join(["font-src 'self' data:", ...$s('font')]),
            "img-src 'self' data: blob: https:",
            $join(["connect-src 'self'", ...$s('connect')]),
            $join(["frame-src 'self'", ...$s('frame')]),
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            $join(["form-action 'self'", ...$s('form')]),
        ]);
    }
}
