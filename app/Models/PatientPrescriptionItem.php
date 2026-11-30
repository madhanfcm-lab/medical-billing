<?php

namespace App\Models;

use App\Models\Builders\PrescriptionItemBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One medicine line of a prescription. Structured fields describe what the doctor decided; the older free-text columns (drug, dosage,
 * frequency, duration, instructions) are always filled too (composed from the structured values), so old screens and prints keep working.
 * A line of a final or superseded prescription is never created, changed or removed through the model.
 */
class PatientPrescriptionItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'position', 'medicine_id', 'drug', 'strength', 'dosage_form', 'route', 'dose_amount', 'dose_unit', 'dosage', 'frequency_code', 'frequency_hours',
        'sched_morning', 'sched_afternoon', 'sched_night', 'frequency', 'timing', 'duration_value', 'duration_unit', 'duration', 'quantity', 'quantity_unit',
        'refills', 'start_date', 'instructions', 'notes',
    ];

    /** The columns a line carries (for snapshots and for copying a prescription into a correction). */
    public const SNAPSHOT = [
        'medicine_id', 'drug', 'strength', 'dosage_form', 'route', 'dose_amount', 'dose_unit', 'dosage', 'frequency_code', 'frequency_hours',
        'sched_morning', 'sched_afternoon', 'sched_night', 'frequency', 'timing', 'duration_value', 'duration_unit', 'duration', 'quantity', 'quantity_unit',
        'refills', 'start_date', 'instructions', 'notes',
    ];

    protected function casts(): array
    {
        return ['dose_amount' => 'float', 'quantity' => 'float', 'sched_morning' => 'float', 'sched_afternoon' => 'float', 'sched_night' => 'float', 'start_date' => 'date:Y-m-d'];
    }

    public function newEloquentBuilder($query): PrescriptionItemBuilder
    {
        return new PrescriptionItemBuilder($query);
    }

    protected static function booted(): void
    {
        $guard = function (PatientPrescriptionItem $item) {
            $status = PatientPrescription::withoutGlobalScopes()->withTrashed()->whereKey($item->patient_prescription_id)->value('status');
            if ($status !== null && $status !== PatientPrescription::DRAFT) {
                throw new LogicException('The lines of a final prescription cannot be changed. Start a correction instead.');
            }
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(PatientPrescription::class, 'patient_prescription_id');
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
