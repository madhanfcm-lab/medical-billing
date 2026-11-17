<?php

use App\Http\Controllers\Expenses\ExpenseCategoryController;
use App\Http\Controllers\Expenses\ExpenseController;
use App\Http\Controllers\Expenses\ExpenseRecurringController;
use App\Http\Controllers\Expenses\ProfitLossController;
use Illuminate\Support\Facades\Route;

// Phase 6: expenses and profit & loss. Static paths come before the {expense} wildcard.
// Record-level rules (who may edit, approve ...) live in ExpensePolicy; the middleware is the coarse permission gate.
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])->prefix('expenses')->name('expenses.')->group(function () {
    Route::get('profit-loss', [ProfitLossController::class, 'index'])->middleware('permission:finance.pnl')->name('pnl');

    Route::middleware('permission:expenses.manage')->group(function () {
        Route::get('categories', [ExpenseCategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [ExpenseCategoryController::class, 'store'])->name('categories.store');
        Route::get('categories/{category}/edit', [ExpenseCategoryController::class, 'edit'])->name('categories.edit');
        Route::put('categories/{category}', [ExpenseCategoryController::class, 'update'])->name('categories.update');
        Route::post('categories/{category}/toggle', [ExpenseCategoryController::class, 'toggle'])->name('categories.toggle');

        Route::get('recurring', [ExpenseRecurringController::class, 'index'])->name('recurring.index');
        Route::get('recurring/create', [ExpenseRecurringController::class, 'create'])->name('recurring.create');
        Route::post('recurring', [ExpenseRecurringController::class, 'store'])->name('recurring.store');
        Route::get('recurring/{recurring}/edit', [ExpenseRecurringController::class, 'edit'])->name('recurring.edit');
        Route::put('recurring/{recurring}', [ExpenseRecurringController::class, 'update'])->name('recurring.update');
        Route::post('recurring/{recurring}/toggle', [ExpenseRecurringController::class, 'toggle'])->name('recurring.toggle');
        Route::post('recurring/{recurring}/generate', [ExpenseRecurringController::class, 'generate'])->middleware('throttle:20,1')->name('recurring.generate');
    });

    Route::middleware('permission:expenses.view')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('index');
        Route::get('create', [ExpenseController::class, 'create'])->name('create');
        Route::post('/', [ExpenseController::class, 'store'])->name('store');
        Route::get('{expense}', [ExpenseController::class, 'show'])->name('show');
        Route::get('{expense}/receipt', [ExpenseController::class, 'receipt'])->name('receipt');
        Route::get('{expense}/edit', [ExpenseController::class, 'edit'])->name('edit');
        Route::put('{expense}', [ExpenseController::class, 'update'])->name('update');
        Route::delete('{expense}', [ExpenseController::class, 'destroy'])->name('destroy');
        Route::post('{expense}/submit', [ExpenseController::class, 'submit'])->name('submit');
        Route::post('{expense}/approve', [ExpenseController::class, 'approve'])->name('approve');
        Route::post('{expense}/reject', [ExpenseController::class, 'reject'])->name('reject');
        Route::post('{expense}/reverse', [ExpenseController::class, 'reverse'])->name('reverse');
    });
});
