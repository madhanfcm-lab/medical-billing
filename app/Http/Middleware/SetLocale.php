<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 9. Picks the interface language for this request: the signed-in person's saved choice (staff or patient portal),
 * else the session, else the cookie (public website visitors), else English. Anything unknown falls back to English.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);
        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $candidates = [
            auth()->user()?->locale,
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->cookie(config('i18n.cookie')),
        ];
        if ($request->is('patient', 'patient/*')) {
            array_unshift($candidates, auth('patient')->user()?->locale);
        }

        foreach ($candidates as $code) {
            if (is_string($code) && Locales::supports($code)) {
                return $code;
            }
        }

        return Locales::default();
    }
}
