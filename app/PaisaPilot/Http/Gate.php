<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Support\PpException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The off switch, JSON only, never cached. */
class Gate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('paisapilot.enabled')) {
            throw new PpException(404, 'disabled', 'Not available.');
        }
        $request->headers->set('Accept', 'application/json');
        $schema = $request->header('X-PP-Schema-Version');
        if ($schema !== null && $schema !== '1') {
            throw new PpException(426, 'upgrade_required', 'This data version is not supported.');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
