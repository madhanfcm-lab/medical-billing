<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A token can be limited to some abilities ("patients:read"). The person's own permission is checked separately: both must allow. */
class CheckApiAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $token = $request->attributes->get('api_token');

        foreach ($abilities as $ability) {
            abort_unless($token && $token->can($ability), 403, 'This token is not allowed to do that.');
        }

        return $next($request);
    }
}
