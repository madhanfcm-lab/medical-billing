<?php

use App\Http\Controllers\Records\PatientClinicalNoteController;
use App\Http\Controllers\Records\PatientConditionController;
use App\Http\Controllers\Records\PatientDocumentController;
use App\Http\Controllers\Records\PatientMedicationController;
use App\Http\Controllers\Records\PatientPrescriptionController;
use App\Http\Controllers\Records\PatientRecordController;
use Illuminate\Support\Facades\Route;

/*
| Patient medical records (Phase 4). Every route sits under patients/{patient}/records; {patient} resolves through the branch and
| clinic scopes. The fine-grained rules (records.view / records.manage / prescriptions.manage / records.documents, plus "this doctor
| may see this patient") are enforced by PatientPolicy inside the controllers and form requests; the route middleware only keeps
| people who hold none of the record permissions out.
*/
Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])
    ->prefix('patients/{patient}/records')->name('records.')->group(function () {
        Route::get('/', [PatientRecordController::class, 'index'])->middleware('permission:records.view|records.documents')->name('index');

        Route::middleware('permission:records.manage')->group(function () {
            Route::put('/profile', [PatientRecordController::class, 'updateProfile'])->name('profile.update');
            Route::post('/conditions', [PatientConditionController::class, 'store'])->name('conditions.store');
            Route::put('/conditions/{condition}', [PatientConditionController::class, 'update'])->name('conditions.update');
            Route::delete('/conditions/{condition}', [PatientConditionController::class, 'destroy'])->name('conditions.destroy');
            Route::post('/medications', [PatientMedicationController::class, 'store'])->name('medications.store');
            Route::put('/medications/{medication}', [PatientMedicationController::class, 'update'])->name('medications.update');
            Route::delete('/medications/{medication}', [PatientMedicationController::class, 'destroy'])->name('medications.destroy');
            Route::post('/notes', [PatientClinicalNoteController::class, 'store'])->name('notes.store');
            Route::put('/notes/{note}', [PatientClinicalNoteController::class, 'update'])->name('notes.update');
            Route::delete('/notes/{note}', [PatientClinicalNoteController::class, 'destroy'])->name('notes.destroy');
        });

        Route::middleware('permission:prescriptions.manage')->group(function () {
            Route::get('/prescriptions/create', [PatientPrescriptionController::class, 'create'])->name('prescriptions.create');
            Route::post('/prescriptions', [PatientPrescriptionController::class, 'store'])->name('prescriptions.store');
            Route::get('/prescriptions/{prescription}/edit', [PatientPrescriptionController::class, 'edit'])->whereNumber('prescription')->name('prescriptions.edit');
            Route::put('/prescriptions/{prescription}', [PatientPrescriptionController::class, 'update'])->whereNumber('prescription')->name('prescriptions.update');
            Route::post('/prescriptions/{prescription}/finalize', [PatientPrescriptionController::class, 'finalize'])->whereNumber('prescription')->name('prescriptions.finalize');
            Route::post('/prescriptions/{prescription}/correct', [PatientPrescriptionController::class, 'correct'])->whereNumber('prescription')->name('prescriptions.correct');
            Route::delete('/prescriptions/{prescription}', [PatientPrescriptionController::class, 'destroy'])->whereNumber('prescription')->name('prescriptions.destroy');
        });
        Route::get('/prescriptions/{prescription}/print', [PatientPrescriptionController::class, 'print'])->middleware('permission:records.view')->name('prescriptions.print');

        Route::middleware('permission:records.documents')->group(function () {
            Route::post('/documents', [PatientDocumentController::class, 'store'])->middleware('throttle:30,1')->name('documents.store');
            Route::get('/documents/{document}', [PatientDocumentController::class, 'show'])->name('documents.show');
            Route::delete('/documents/{document}', [PatientDocumentController::class, 'destroy'])->name('documents.destroy');
        });
    });
