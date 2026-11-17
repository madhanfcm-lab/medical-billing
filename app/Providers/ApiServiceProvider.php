<?php

namespace App\Providers;

use App\Http\Middleware\Api\AuthenticateApiToken;
use App\Http\Middleware\Api\CheckApiAbility;
use App\Http\Middleware\Api\EnforceApiSubscription;
use App\Http\Middleware\Api\ForceJson;
use App\Http\Middleware\Api\ResolveApiBranch;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Phase 10 (REST API): middleware aliases and rate limiters, kept out of the shared AppServiceProvider. */
class ApiServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('api.json', ForceJson::class);
        $router->aliasMiddleware('api.auth', AuthenticateApiToken::class);
        $router->aliasMiddleware('api.branch', ResolveApiBranch::class);
        $router->aliasMiddleware('api.subscription', EnforceApiSubscription::class);
        $router->aliasMiddleware('api.ability', CheckApiAbility::class);

        // Every call: per token (or per address when there is none) and a wider ceiling per address, which also stops token guessing.
        RateLimiter::for('api', function (Request $request) {
            $bearer = (string) $request->bearerToken();

            return [
                Limit::perMinute(max((int) config('api.rate_limit_per_token'), 1))->by('api-token:'.($bearer !== '' ? hash('sha256', $bearer) : $request->ip())),
                Limit::perMinute(max((int) config('api.rate_limit_per_ip'), 1))->by('api-ip:'.$request->ip()),
            ];
        });

        // Sign-in is the only door without a token, so it is the strictest: few tries per e-mail and address, and per address overall.
        RateLimiter::for('api-login', fn (Request $request) => [
            Limit::perMinute(max((int) config('api.login_attempts_per_email'), 1))->by('api-login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(max((int) config('api.login_attempts_per_ip'), 1))->by('api-login-ip:'.$request->ip()),
        ]);
    }
}
