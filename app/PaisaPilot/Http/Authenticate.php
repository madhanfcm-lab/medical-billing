<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\Tokens;
use App\PaisaPilot\Support\Limit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Signs the request in from "Authorization: Bearer {id}|{secret}". Laravel's guards and the clinic's users are not touched. */
class Authenticate
{
    public function __construct(private readonly Tokens $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        Limit::hit('ip:'.$request->ip(), 600, 60);   // also slows token guessing
        [$token, $user] = $this->tokens->resolve($request->bearerToken());
        Limit::hit('token:'.$token->id, (int) config('paisapilot.rate.token_per_minute'), 60);

        $request->attributes->set('pp_user', $user);
        $request->attributes->set('pp_token', $token);

        return $next($request);
    }
}
