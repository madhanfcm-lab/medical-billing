<?php

namespace App\Http\Middleware\Api;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Support\CurrentBranch;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs the request in from "Authorization: Bearer {id}|{secret}". There is no session and no cookie: the token is the
 * only credential. Revoked, expired or unknown tokens, and logins that are deactivated or whose clinic is suspended, are refused.
 */
class AuthenticateApiToken
{
    public function __construct(private readonly ApiTokenService $tokens, private readonly CurrentBranch $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        // A previous request (in a long-lived worker or a test) must not leak its person or branch into this one.
        $this->current->clear();
        Auth::forgetGuards();

        $token = $this->tokens->find($request->bearerToken());
        $user = $token ? User::query()->find($token->user_id) : null;   // nothing is branch-filtered yet, so this finds the person wherever they work

        if (! $token || ! $user) {
            throw new AuthenticationException('Unauthenticated.', ['api']);
        }

        if ($reason = $this->tokens->denial($user)) {
            abort(403, $reason);
        }

        $this->tokens->touch($token);

        Auth::guard('web')->setUser($user);   // policies, gates and spatie permissions resolve the person through the default guard
        Auth::shouldUse('web');
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
