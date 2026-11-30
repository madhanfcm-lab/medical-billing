<?php

use App\Http\Controllers\PharmacyController;
use App\Http\Middleware\EnsurePharmacyEnabled;
use Illuminate\Support\Facades\Route;

/*
| Pharmacy dispensing and medicine billing, optional per clinic (setting "pharmacy_enabled"; off = these URLs are 404 and prescribing is unchanged).
| Viewing, dispensing and billing are three separate permissions. Nothing here edits a prescription.
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', EnsurePharmacyEnabled::class])->prefix('pharmacy')->name('pharmacy.')->group(function () {
    Route::middleware('permission:pharmacy.view')->group(function () {
        Route::get('/', [PharmacyController::class, 'index'])->name('index');
        Route::get('/prescriptions/{prescription}', [PharmacyController::class, 'show'])->whereNumber('prescription')->name('show');
    });
    Route::post('/prescriptions/{prescription}/dispense', [PharmacyController::class, 'dispense'])->whereNumber('prescription')->middleware('permission:pharmacy.dispense')->name('dispense');
    Route::post('/dispensings/{dispensing}/bill', [PharmacyController::class, 'bill'])->whereNumber('dispensing')->middleware('permission:pharmacy.bill')->name('bill');
});
