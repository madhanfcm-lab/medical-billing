<?php

use App\Http\Middleware\EnforceSubscription;
use App\Http\Middleware\EnsureEmailIsVerifiedIfRequired;
use App\Http\Middleware\EnsurePortalAccount;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoIndexPrivateAreas;
use App\Http\Middleware\ResolveBranch;
use App\Http\Middleware\ResolveClinicPath;
use App\Http\Middleware\ResolveTenantHost;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SeparateHosts;
use App\Support\ApiExceptionRenderer;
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
        api: __DIR__.'/../routes/api.php',   // Phase 10: REST API, /api/v1
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['webhooks/razorpay']);
        // A clinic's name at the start of the path (yourapp.com/harya) is read before routing.
        $middleware->prepend(ResolveClinicPath::class);
        // Host separation (config/hosts.php) comes before everything else, so it also runs before sessions.
        $middleware->prepend(SeparateHosts::class);
        // Security headers on every response (web, API, errors); added first so redirects from SeparateHosts get them too.
        $middleware->prepend(SecurityHeaders::class);
        // AuthenticateSession ends a staff login's other sessions when its password changes (it ignores requests with no staff user, so the patient portal guard is untouched).
        $middleware->web(append: [ResolveTenantHost::class, NoIndexPrivateAreas::class, \App\Http\Middleware\AuthenticateStaffSession::class]);

        $middleware->redirectGuestsTo(fn ($request) => $request->is('patient', 'patient/*') ? route('portal.login') : route('login'));

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'active' => EnsureUserIsActive::class,
            'branch' => ResolveBranch::class,
            'subscription' => EnforceSubscription::class,
            'verified.if.required' => EnsureEmailIsVerifiedIfRequired::class,
            'portal' => EnsurePortalAccount::class,
        ]);

        // The branch must be known before route-model binding looks a record up, or /invoices/{id} would find another branch's bill.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveBranch::class);
        // …and the clinic's own address has to be known before that.
        $middleware->prependToPriorityList(before: ResolveBranch::class, prepend: ResolveTenantHost::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Phase 10: /api/* always answers in JSON with one error shape.
        $exceptions->shouldRenderJsonWhen(fn ($request, $e) => ApiExceptionRenderer::handles($request) || $request->expectsJson());
        $exceptions->render(fn (Throwable $e, $request) => ApiExceptionRenderer::handles($request) ? ApiExceptionRenderer::render($e, $request) : null);
    })->create();
