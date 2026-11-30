<?php

use App\Http\Controllers\InvestigationCatalogueController;
use App\Http\Controllers\InvestigationController;
use Illuminate\Support\Facades\Route;

/*
| Internal investigations (lab, imaging, ECG, other tests): the catalogue, requests, status, results and billing. There is no outside laboratory.
| Patient-level routes are authorized by PatientPolicy (the permission AND "this person may see this patient").
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])->group(function () {
    Route::prefix('investigations')->name('investigations.')->group(function () {
        Route::get('/', [InvestigationController::class, 'index'])->middleware('permission:investigations.view')->name('index');

        Route::middleware('permission:investigations.manage')->prefix('catalogue')->name('catalogue.')->group(function () {
            Route::get('/', [InvestigationCatalogueController::class, 'index'])->name('index');
            Route::post('/', [InvestigationCatalogueController::class, 'store'])->name('store');
            Route::put('/{investigation}', [InvestigationCatalogueController::class, 'update'])->whereNumber('investigation')->name('update');
            Route::post('/{investigation}/toggle', [InvestigationCatalogueController::class, 'toggle'])->whereNumber('investigation')->name('toggle');
        });
    });

    Route::prefix('patients/{patient}/investigations')->name('investigations.')->group(function () {
        Route::get('/', [InvestigationController::class, 'patient'])->middleware('permission:investigations.view')->name('patient');
        Route::middleware('permission:investigations.request')->group(function () {
            Route::get('/create', [InvestigationController::class, 'create'])->name('create');
            Route::post('/', [InvestigationController::class, 'store'])->name('store');
            Route::post('/items/{item}/cancel', [InvestigationController::class, 'cancel'])->whereNumber('item')->name('cancel');
        });
        Route::middleware('permission:investigations.result')->group(function () {
            Route::post('/items/{item}/start', [InvestigationController::class, 'start'])->whereNumber('item')->name('start');
            Route::post('/items/{item}/result', [InvestigationController::class, 'result'])->whereNumber('item')->middleware('throttle:30,1')->name('result');
        });
        Route::post('/bill', [InvestigationController::class, 'bill'])->middleware('permission:investigations.bill')->name('bill');
        Route::get('/items/{item}/files/{document}', [InvestigationController::class, 'file'])->whereNumber(['item', 'document'])->middleware('permission:investigations.view')->name('file');
    });
});
