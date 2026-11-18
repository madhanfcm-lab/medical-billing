<?php

use App\Http\Controllers\Platform\DemoRequestController;
use Illuminate\Support\Facades\Route;

// Demo requests from the product website, for the platform owner (served on the admin host while host separation is on).
Route::middleware(['auth', 'active', 'can:platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/demo-requests', [DemoRequestController::class, 'index'])->name('demo-requests.index');
});
