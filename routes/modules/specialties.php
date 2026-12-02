<?php

use App\Http\Controllers\ClinicSpecialtyController;
use App\Http\Controllers\Platform\OrganizationSetupController;
use App\Http\Controllers\Platform\SpecialtyController;
use Illuminate\Support\Facades\Route;

// Specialties (multi-specialty programme, agent A-2). Loaded automatically by routes/web.php.

// The platform owner: enable/disable specialties per clinic, review list, "Set up this clinic".
Route::middleware(['auth', 'active', 'can:platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/specialty-review', [SpecialtyController::class, 'review'])->name('specialties.review');
    Route::post('/organizations/{organization}/specialty-review', [SpecialtyController::class, 'reviewAction'])->name('organizations.specialty-review.store');
    Route::get('/organizations/{organization}/specialties', [SpecialtyController::class, 'edit'])->name('organizations.specialties.edit');
    Route::put('/organizations/{organization}/specialties', [SpecialtyController::class, 'update'])->name('organizations.specialties.update');
    Route::post('/organizations/{organization}/specialties/apply-preset', [SpecialtyController::class, 'applyPreset'])->name('organizations.specialties.apply-preset');
    Route::get('/organizations/{organization}/setup', [OrganizationSetupController::class, 'create'])->name('organizations.setup');
    Route::post('/organizations/{organization}/setup', [OrganizationSetupController::class, 'store'])->name('organizations.setup.store');
});

// A clinic admin: read-only list of their own specialties.
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', 'permission:settings.manage'])->group(function () {
    Route::get('/settings/specialties', [ClinicSpecialtyController::class, 'index'])->name('specialties.index');
});
