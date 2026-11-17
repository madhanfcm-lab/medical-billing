<?php

use App\Http\Middleware\EnforceSubscription;
use App\Http\Middleware\EnsureEmailIsVerifiedIfRequired;
use App\Http\Middleware\EnsurePortalAccount;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoIndexPrivateAreas;
use App\Http\Middleware\ResolveBranch;
use App\Http\Middleware\ResolveTenantHost;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackWebsiteVisit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['webhooks/razorpay', 'track']);
        $middleware->web(append: [ResolveTenantHost::class, SetLocale::class, NoIndexPrivateAreas::class]);

        $middleware->redirectGuestsTo(fn ($request) => $request->is('patient', 'patient/*') ? route('portal.login') : route('login'));

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'active' => EnsureUserIsActive::class,
            'branch' => ResolveBranch::class,
            'subscription' => EnforceSubscription::class,
            'verified.if.required' => EnsureEmailIsVerifiedIfRequired::class,
            'track.visit' => TrackWebsiteVisit::class,
            'portal' => EnsurePortalAccount::class,
        ]);

        // The branch must be known before route-model binding looks a record up, or /invoices/{id} would find another branch's bill.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveBranch::class);
        // …and the clinic's own address has to be known before that.
        $middleware->prependToPriorityList(before: ResolveBranch::class, prepend: ResolveTenantHost::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
