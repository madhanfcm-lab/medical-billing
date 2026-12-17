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

        // The pipeline has already turned an exception into the application's generic error. Anything that is not one of
        // ours is replaced, so no framework message, class or value ever reaches the phone. Clinic routes never pass here.
        $exception = $response->exception ?? null;
        if ($exception !== null && ! $exception instanceof PpException) {
            $status = $response->getStatusCode() >= 500 ? 500 : $response->getStatusCode();
            $response = (new PpException($status, $status === 500 ? 'server_error' : 'bad_request', $status === 500 ? 'Something went wrong. Try again later.' : 'The request could not be processed.'))->render();
        }
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
