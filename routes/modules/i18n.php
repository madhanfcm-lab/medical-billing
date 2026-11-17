<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

// Phase 9: language switcher. Open to everyone (login page, public website, patient portal, staff app); it only changes the display language.
Route::post('/locale', [LocaleController::class, 'update'])->middleware('throttle:60,1')->name('locale.switch');
