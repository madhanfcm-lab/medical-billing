<?php

use App\Http\Controllers\InventoryCategoryController;
use App\Http\Controllers\InventoryItemController;
use App\Http\Controllers\InventoryOverviewController;
use App\Http\Controllers\InventoryPurchaseController;
use App\Http\Controllers\InventoryPurchaseReturnController;
use App\Http\Controllers\InventorySettingsController;
use App\Http\Controllers\InventoryStockController;
use App\Http\Controllers\InventorySupplierController;
use App\Http\Controllers\InventoryTransferController;
use Illuminate\Support\Facades\Route;

// Inventory and consumables. Stock is per branch; items, categories and suppliers are shared by the clinic.
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])->prefix('inventory')->name('inventory.')->group(function () {
    // manage: declared before the {item}/{purchase} wildcards so "create" is never taken for an id
    Route::middleware('permission:inventory.manage')->group(function () {
        Route::resource('items', InventoryItemController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
        Route::resource('categories', InventoryCategoryController::class)->except('show');
        Route::get('purchases/create', [InventoryPurchaseController::class, 'create'])->name('purchases.create');
        Route::post('purchases', [InventoryPurchaseController::class, 'store'])->name('purchases.store');
        Route::post('purchases/{purchase}/receive', [InventoryPurchaseController::class, 'receive'])->name('purchases.receive');
        Route::post('purchases/{purchase}/cancel', [InventoryPurchaseController::class, 'cancel'])->name('purchases.cancel');
        Route::get('purchases/{purchase}/returns/create', [InventoryPurchaseReturnController::class, 'create'])->name('purchases.returns.create');
        Route::post('purchases/{purchase}/returns', [InventoryPurchaseReturnController::class, 'store'])->name('purchases.returns.store');
        Route::get('usage', [InventoryStockController::class, 'createUsage'])->name('usage.create');
        Route::post('usage', [InventoryStockController::class, 'storeUsage'])->name('usage.store');
        Route::get('transfers/create', [InventoryTransferController::class, 'create'])->name('transfers.create');
        Route::post('transfers', [InventoryTransferController::class, 'store'])->name('transfers.store');
    });

    Route::middleware('permission:inventory.adjust')->group(function () {
        Route::post('movements/{movement}/reverse', [InventoryStockController::class, 'reverseUsage'])->name('movements.reverse');
        Route::get('adjustments/create', [InventoryStockController::class, 'createAdjustment'])->name('adjustments.create');
        Route::post('adjustments', [InventoryStockController::class, 'storeAdjustment'])->name('adjustments.store');
        Route::get('settings', [InventorySettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [InventorySettingsController::class, 'update'])->name('settings.update');
    });

    Route::middleware('permission:suppliers.manage')->group(function () {
        Route::resource('suppliers', InventorySupplierController::class)->except('show');
    });

    Route::middleware('permission:inventory.view')->group(function () {
        Route::get('/', [InventoryOverviewController::class, 'index'])->name('index');
        Route::get('alerts', [InventoryOverviewController::class, 'alerts'])->name('alerts');
        Route::get('valuation', [InventoryOverviewController::class, 'valuation'])->name('valuation');
        Route::get('movements', [InventoryStockController::class, 'movements'])->name('movements.index');
        Route::resource('items', InventoryItemController::class)->only(['index', 'show']);
        Route::get('purchases', [InventoryPurchaseController::class, 'index'])->name('purchases.index');
        Route::get('purchases/{purchase}', [InventoryPurchaseController::class, 'show'])->name('purchases.show');
        Route::get('returns', [InventoryPurchaseReturnController::class, 'index'])->name('returns.index');
        Route::get('returns/{purchaseReturn}', [InventoryPurchaseReturnController::class, 'show'])->name('returns.show');
        Route::get('transfers', [InventoryTransferController::class, 'index'])->name('transfers.index');
        Route::get('transfers/{transfer}', [InventoryTransferController::class, 'show'])->name('transfers.show');
    });
});
