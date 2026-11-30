<?php

use App\Enums\Specialty;
use App\Http\Controllers\Consultations\ConsultationController;
use App\Http\Controllers\Consultations\TherapyController;
use App\Http\Middleware\EnsureSpecialty;
use Illuminate\Support\Facades\Route;

/*
| Specialty consultations (agent B-1). Loaded automatically by routes/web.php.
|
| /visits/{visit}/consultations/{specialty}: one consultation per visit and specialty. {specialty} is limited to the known keys here; whether the
| clinic has that specialty (and a template for it) is decided by ConsultationService::templateFor(), which answers 404 otherwise.
| The fine-grained rules (who may see/change a visit's consultation) are in VisitConsultationPolicy; the route middleware only keeps people
| without the permission out.
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])->group(function () {
    // Diagnoses this clinic has written before, for the type-ahead on the consultation form.
    Route::get('consultations/diagnosis-suggestions', [ConsultationController::class, 'diagnosisSuggestions'])->middleware('permission:consultations.view')->name('consultations.diagnosis-suggestions');

    Route::prefix('visits/{visit}/consultations/{specialty}')->where(['specialty' => implode('|', array_map(fn (Specialty $s) => $s->value, Specialty::cases()))])
        ->name('consultations.')->group(function () {
            Route::middleware('permission:consultations.view')->group(function () {
                Route::get('/', [ConsultationController::class, 'show'])->name('show');
                Route::get('/print', [ConsultationController::class, 'print'])->name('print');
                Route::get('/pdf', [ConsultationController::class, 'pdf'])->name('pdf');
                Route::get('/spectacle', [ConsultationController::class, 'spectacle'])->name('spectacle');
            });
            Route::middleware('permission:consultations.manage')->group(function () {
                Route::post('/', [ConsultationController::class, 'save'])->name('save');
                Route::post('/reopen', [ConsultationController::class, 'reopen'])->name('reopen');
            });
        });

    // Physiotherapy therapy plans and sessions: only for clinics that have Physiotherapy.
    Route::middleware(EnsureSpecialty::class.':physiotherapy')->group(function () {
        Route::get('/therapy-plans', [TherapyController::class, 'index'])->middleware('permission:consultations.view')->name('therapy.plans.index');

        Route::prefix('patients/{patient}/therapy-plans')->name('therapy.')->group(function () {
            Route::get('{plan}', [TherapyController::class, 'show'])->whereNumber('plan')->middleware('permission:consultations.view')->name('plans.show');
            Route::middleware('permission:consultations.manage')->group(function () {
                Route::post('/', [TherapyController::class, 'store'])->name('plans.store');
                Route::put('{plan}', [TherapyController::class, 'update'])->whereNumber('plan')->name('plans.update');
                Route::post('{plan}/status', [TherapyController::class, 'status'])->whereNumber('plan')->name('plans.status');
                Route::post('{plan}/sessions', [TherapyController::class, 'storeSession'])->whereNumber('plan')->name('sessions.store');
                Route::put('{plan}/sessions/{session}', [TherapyController::class, 'updateSession'])->whereNumber(['plan', 'session'])->name('sessions.update');
            });
        });
    });
});
