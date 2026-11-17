<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\PatientRecordService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** Common ground of the medical-record controllers: they work on one patient and never on another patient's rows. */
abstract class RecordsController extends Controller
{
    public function __construct(protected readonly PatientRecordService $records) {}

    /** A record id from the URL must belong to the patient in the URL (the branch and clinic scopes already apply). */
    protected function owned(Model $record, Patient $patient): void
    {
        abort_unless((int) $record->patient_id === (int) $patient->id, 404);
    }

    protected function back(Patient $patient, string $tab, string $message): RedirectResponse
    {
        return redirect()->route('records.index', ['patient' => $patient, 'tab' => $tab])->with('success', $message);
    }
}
