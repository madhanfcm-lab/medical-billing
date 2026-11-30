<?php

use App\Http\Controllers\CarePlanController;
use App\Http\Middleware\EnsureCarePlans;
use Illuminate\Support\Facades\Route;

/*
| Care plans: treatment and procedure plans with an estimate, for clinics that treat more than teeth (a dental-only clinic uses its dental plans).
| Patient-level routes are authorized by PatientPolicy (the permission AND "this person may see this patient"). Billing is a separate permission.
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', EnsureCarePlans::class])->prefix('patients/{patient}/care-plans')->name('care-plans.')->group(function () {
    Route::middleware('permission:care_plans.view')->group(function () {
        Route::get('/', [CarePlanController::class, 'index'])->name('index');
        Route::get('/{plan}', [CarePlanController::class, 'show'])->whereNumber('plan')->name('show');
        Route::get('/{plan}/print', [CarePlanController::class, 'print'])->whereNumber('plan')->name('print');
    });
    Route::middleware('permission:care_plans.manage')->group(function () {
        Route::get('/create', [CarePlanController::class, 'create'])->name('create');
        Route::post('/', [CarePlanController::class, 'store'])->name('store');
        Route::get('/{plan}/edit', [CarePlanController::class, 'edit'])->whereNumber('plan')->name('edit');
        Route::put('/{plan}', [CarePlanController::class, 'update'])->whereNumber('plan')->name('update');
        Route::post('/{plan}/accept', [CarePlanController::class, 'accept'])->whereNumber('plan')->name('accept');
        Route::post('/{plan}/items/{item}/done', [CarePlanController::class, 'done'])->whereNumber(['plan', 'item'])->name('done');
        Route::post('/{plan}/items/{item}/cancel', [CarePlanController::class, 'cancelItem'])->whereNumber(['plan', 'item'])->name('items.cancel');
        Route::post('/{plan}/cancel', [CarePlanController::class, 'cancel'])->whereNumber('plan')->name('cancel');
    });
    Route::post('/{plan}/bill', [CarePlanController::class, 'bill'])->whereNumber('plan')->middleware('permission:care_plans.bill')->name('bill');
});
