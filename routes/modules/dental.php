<?php

use App\Http\Controllers\DentalAttachmentController;
use App\Http\Controllers\DentalChartController;
use App\Http\Controllers\DentalPlanController;
use App\Http\Middleware\EnsureSpecialty;
use Illuminate\Support\Facades\Route;

// Dental treatment management (Phase 2). Everything hangs off a patient; the policy (DentalPlanPolicy) adds the
// record-level rule on top of these permissions: a doctor only reaches patients they have treated.
// EnsureSpecialty hides the whole module (404) from clinics that do not have Dental (PLAN 5.1: unreviewed clinics keep it).
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', EnsureSpecialty::class.':dental'])->group(function () {
    Route::get('/dental/plans', [DentalPlanController::class, 'index'])->name('dental.plans.index')->middleware('permission:dental.view');

    Route::prefix('patients/{patient}/dental')->name('dental.')->group(function () {
        Route::middleware('permission:dental.view')->group(function () {
            Route::get('/', [DentalChartController::class, 'show'])->name('show');
            Route::get('plans/{plan}', [DentalPlanController::class, 'show'])->whereNumber('plan')->name('plans.show');
            Route::post('bill', [DentalPlanController::class, 'bill'])->name('bill');   // also needs invoices.create (policy)
        });

        Route::middleware('permission:dental.manage')->group(function () {
            Route::post('findings', [DentalChartController::class, 'storeFinding'])->name('findings.store');
            Route::post('findings/{finding}/void', [DentalChartController::class, 'voidFinding'])->name('findings.void');
            Route::post('notes', [DentalChartController::class, 'storeNote'])->name('notes.store');

            Route::get('plans/create', [DentalPlanController::class, 'create'])->name('plans.create');
            Route::post('plans', [DentalPlanController::class, 'store'])->name('plans.store');
            Route::put('plans/{plan}', [DentalPlanController::class, 'update'])->name('plans.update');
            Route::post('plans/{plan}/cancel-remaining', [DentalPlanController::class, 'cancelRemaining'])->name('plans.cancel-remaining');
            Route::post('plans/{plan}/items', [DentalPlanController::class, 'storeItem'])->name('items.store');
            Route::put('items/{item}', [DentalPlanController::class, 'updateItem'])->name('items.update');
            Route::post('items/{item}/status', [DentalPlanController::class, 'changeStatus'])->name('items.status');
        });

        Route::middleware('permission:dental.files')->group(function () {
            Route::post('attachments', [DentalAttachmentController::class, 'store'])->name('attachments.store');
            Route::get('attachments/{attachment}', [DentalAttachmentController::class, 'show'])->name('attachments.show');
            Route::delete('attachments/{attachment}', [DentalAttachmentController::class, 'destroy'])->name('attachments.destroy');
        });
    });
});
