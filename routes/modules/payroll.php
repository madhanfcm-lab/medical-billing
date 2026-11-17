<?php

use App\Http\Controllers\Payroll\PayrollEntryController;
use App\Http\Controllers\Payroll\PayrollRunController;
use App\Http\Controllers\Payroll\PayrollStructureController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])->prefix('payroll')->name('payroll.')->group(function () {
    // Read: structures, runs, entries (payroll.view)
    Route::middleware('permission:payroll.view')->group(function () {
        Route::get('/', [PayrollRunController::class, 'index'])->name('index');
        Route::get('/runs/{run}', [PayrollRunController::class, 'show'])->whereNumber('run')->name('runs.show');
        Route::get('/entries/{entry}', [PayrollEntryController::class, 'show'])->whereNumber('entry')->name('entries.show');
        Route::get('/structures', [PayrollStructureController::class, 'index'])->name('structures.index');
        Route::get('/structures/{employee}', [PayrollStructureController::class, 'edit'])->whereNumber('employee')->name('structures.edit');
    });

    // Prepare: structures, generate, adjust, review (payroll.manage)
    Route::middleware('permission:payroll.manage')->group(function () {
        Route::get('/runs/create', [PayrollRunController::class, 'create'])->name('runs.create');
        Route::post('/runs', [PayrollRunController::class, 'store'])->name('runs.store');
        Route::post('/runs/{run}/review', [PayrollRunController::class, 'review'])->whereNumber('run')->name('runs.review');
        Route::post('/runs/{run}/reopen', [PayrollRunController::class, 'reopen'])->whereNumber('run')->name('runs.reopen');
        Route::put('/structures/{employee}', [PayrollStructureController::class, 'update'])->whereNumber('employee')->name('structures.update');
        Route::post('/entries/{entry}/refresh', [PayrollEntryController::class, 'refresh'])->whereNumber('entry')->name('entries.refresh');
        Route::post('/entries/{entry}/adjustments', [PayrollEntryController::class, 'addAdjustment'])->whereNumber('entry')->name('entries.adjustments.store');
        Route::delete('/entries/{entry}/adjustments/{line}', [PayrollEntryController::class, 'removeAdjustment'])->whereNumber(['entry', 'line'])->name('entries.adjustments.destroy');
    });

    // Approve (payroll.approve) and pay (payroll.pay) are separate rights
    Route::post('/runs/{run}/approve', [PayrollRunController::class, 'approve'])->whereNumber('run')->middleware('permission:payroll.approve')->name('runs.approve');
    Route::post('/entries/{entry}/pay', [PayrollEntryController::class, 'pay'])->whereNumber('entry')->middleware('permission:payroll.pay')->name('entries.pay');

    // Reversal: the controller checks manage (draft/reviewed) or approve (approved) on top of this
    Route::middleware('permission:payroll.manage|payroll.approve')->group(function () {
        Route::post('/runs/{run}/reverse', [PayrollRunController::class, 'reverse'])->whereNumber('run')->name('runs.reverse');
        Route::post('/entries/{entry}/reverse', [PayrollEntryController::class, 'reverse'])->whereNumber('entry')->name('entries.reverse');
    });

    // Payslips: the policy decides (payroll.view for anyone's, otherwise only your own approved/paid one)
    Route::get('/payslips/{entry}', [PayrollEntryController::class, 'payslip'])->whereNumber('entry')->name('payslips.show');
    Route::get('/payslips/{entry}/pdf', [PayrollEntryController::class, 'payslipPdf'])->whereNumber('entry')->name('payslips.pdf');
    Route::get('/my-payslips', [PayrollEntryController::class, 'my'])->middleware('permission:payroll.self')->name('my');
});
