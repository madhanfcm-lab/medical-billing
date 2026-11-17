<?php

use App\Http\Controllers\Gst\GstReportController;
use Illuminate\Support\Facades\Route;

// Phase 7: GST reports and accountant exports (accountant aids, not GST returns).
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])
    ->prefix('gst')->name('gst.')->group(function () {
        Route::get('/', [GstReportController::class, 'index'])->middleware('permission:gst.view')->name('index');
        Route::get('/export/excel', [GstReportController::class, 'excel'])->middleware('permission:gst.export')->name('excel');
        Route::get('/export/csv/{section}', [GstReportController::class, 'csv'])->middleware('permission:gst.export')->name('csv');
    });
