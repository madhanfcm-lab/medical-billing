<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Signs a staff login out of its other sessions after its password changes (Laravel's AuthenticateSession),
 * but remembers WHOSE password hash it holds, so a different person signing in on the same session
 * (support sign-in, switching accounts) starts clean instead of being logged out.
 */
class AuthenticateStaffSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        if ($request->hasSession() && ($user = $request->user())) {
            if ($request->session()->get('password_hash_owner') !== $user->getAuthIdentifier()) {
                $request->session()->forget('password_hash_'.$this->auth->getDefaultDriver());
                $request->session()->put('password_hash_owner', $user->getAuthIdentifier());
            }
        }

        return parent::handle($request, $next);
    }
}
