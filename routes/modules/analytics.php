<?php

use App\Http\Controllers\Analytics\FinancialDashboardController;
use Illuminate\Support\Facades\Route;

// Phase 3: financial analytics dashboard. Same permission as the reports (reports.view = admin only).
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription', 'permission:reports.view'])
    ->prefix('analytics/financial')->name('analytics.')->group(function () {
        Route::get('/', [FinancialDashboardController::class, 'index'])->name('financial');
        Route::get('/data', [FinancialDashboardController::class, 'data'])->name('financial.data');
    });
