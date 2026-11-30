<?php

use App\Http\Controllers\MedicineController;
use Illuminate\Support\Facades\Route;

/*
| The prescribing catalogue. Doctors and the clinic admin (prescriptions.manage) read it, add to it and switch medicines on and off. It is
| organization-wide (the clinic's), and has nothing to do with stock or billing.
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', 'permission:prescriptions.manage'])->prefix('medicines')->name('medicines.')->group(function () {
    Route::get('/search', [MedicineController::class, 'search'])->name('search');
    Route::get('/', [MedicineController::class, 'index'])->name('index');
    Route::post('/', [MedicineController::class, 'store'])->name('store');
    Route::put('/{medicine}', [MedicineController::class, 'update'])->whereNumber('medicine')->name('update');
    Route::post('/{medicine}/toggle', [MedicineController::class, 'toggle'])->whereNumber('medicine')->name('toggle');
});

/*
| A doctor's saved prescriptions (templates). Created from the prescription form; here they are listed, shared with the clinic or deleted.
| Same permission as writing prescriptions.
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', 'permission:prescriptions.manage'])->prefix('prescription-templates')->name('prescription-templates.')->group(function () {
    Route::get('/', [\App\Http\Controllers\PrescriptionTemplateController::class, 'index'])->name('index');
    Route::post('/{template}/share', [\App\Http\Controllers\PrescriptionTemplateController::class, 'toggleShare'])->whereNumber('template')->name('share');
    Route::delete('/{template}', [\App\Http\Controllers\PrescriptionTemplateController::class, 'destroy'])->whereNumber('template')->name('destroy');
});
