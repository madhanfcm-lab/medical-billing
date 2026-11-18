<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DentalPlanController;
use App\Http\Controllers\Api\V1\DoctorController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\VisitController;
use App\Http\Middleware\EnsureSpecialty;
use App\Http\Middleware\ResolveTenantHost;
use Illuminate\Support\Facades\Route;

/*
| REST API v1 (Phase 10). Served under /api/v1 (the "api" prefix comes from bootstrap/app.php).
|
| Every call: JSON only, rate limited, then (except login) signed in by bearer token, subscription read-only rule,
| branch resolved (X-Branch header / ?branch=), then the permission AND the token ability of the endpoint, then the
| policy of the record. Ids are plain route parameters (not model-bound) so the branch is known before any lookup.
*/
Route::prefix('v1')->name('api.v1.')->middleware(['api.json', 'throttle:api', ResolveTenantHost::class])->group(function () {
    // The only door without a token.
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:api-login')->name('auth.login');

    Route::middleware(['api.auth', 'api.subscription'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');

        Route::middleware('api.branch')->group(function () {
            Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

            Route::middleware(['permission:patients.view', 'api.ability:patients:read'])->group(function () {
                Route::get('patients', [PatientController::class, 'index'])->name('patients.index');
                Route::get('patients/{id}', [PatientController::class, 'show'])->whereNumber('id')->name('patients.show');
            });

            Route::middleware(['permission:appointments.view', 'api.ability:appointments:read'])->group(function () {
                Route::get('doctors', [DoctorController::class, 'index'])->name('doctors.index');
                Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
                Route::get('appointments/{id}', [AppointmentController::class, 'show'])->whereNumber('id')->name('appointments.show');
            });
            Route::post('appointments', [AppointmentController::class, 'store'])
                ->middleware(['permission:appointments.manage', 'api.ability:appointments:write'])->name('appointments.store');

            Route::middleware(['permission:visits.view', 'api.ability:visits:read'])->group(function () {
                Route::get('visits', [VisitController::class, 'index'])->name('visits.index');
                Route::get('visits/{id}', [VisitController::class, 'show'])->whereNumber('id')->name('visits.show');
            });

            Route::middleware(['permission:invoices.view', 'api.ability:invoices:read'])->group(function () {
                Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
                Route::get('invoices/{id}', [InvoiceController::class, 'show'])->whereNumber('id')->name('invoices.show');
            });

            // Receipts: people who collect money, and doctors (invoices.view) for their own patients (PaymentPolicy).
            Route::middleware(['permission:payments.collect|invoices.view', 'api.ability:payments:read'])->group(function () {
                Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
                Route::get('payments/{id}', [PaymentController::class, 'show'])->whereNumber('id')->name('payments.show');
            });

            Route::middleware(['permission:dental.view', 'api.ability:treatments:read', EnsureSpecialty::class.':dental'])->group(function () {
                Route::get('treatment-plans', [DentalPlanController::class, 'index'])->name('treatment-plans.index');
                Route::get('treatment-plans/{id}', [DentalPlanController::class, 'show'])->whereNumber('id')->name('treatment-plans.show');
            });

            Route::get('dashboard/summary', [DashboardController::class, 'summary'])
                ->middleware(['permission:reports.view', 'api.ability:dashboard:read'])->name('dashboard.summary');
        });
    });
});

// Anything else under /api answers with the JSON 404 envelope (never an HTML page).
Route::fallback(fn () => response()->json(['message' => 'Not found.'], 404));
