<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** When REQUIRE_EMAIL_VERIFICATION is on, a new clinic's admin must confirm their e-mail before using the system. */
class EnsureEmailIsVerifiedIfRequired
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (config('clinic.require_email_verification') && $user && ! $user->is_super_admin && ! $user->hasVerifiedEmail()) {
            return $request->expectsJson() ? response()->json(['message' => 'Please verify your e-mail address first.'], 403) : redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
