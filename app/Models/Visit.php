<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    use Auditable, BelongsToBranch, HasFactory, TracksUser;

    protected $fillable = ['patient_id', 'doctor_id', 'visit_date', 'chief_complaint', 'diagnosis', 'treatment_given', 'notes'];

    public function auditLabel(): string
    {
        return 'for '.($this->patient?->name ?? 'patient #'.$this->patient_id).' on '.($this->visit_date?->format('Y-m-d') ?? '');
    }

    /** Clinical free text is never copied into the trail: only that it changed. */
    public function auditMasked(): array
    {
        return ['chief_complaint', 'diagnosis', 'treatment_given', 'notes'];
    }

    protected function casts(): array
    {
        return ['visit_date' => 'date:Y-m-d'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /**
     * The doctor is required, but a reference can be unusable: the doctor belongs to another clinic (the clinic filter hides them, which is
     * correct) or the row is gone. The page must not fail and must not reveal who it was, so the relation answers a placeholder named
     * "Doctor not available" (an empty, unsaved model: it carries nothing from the hidden record). A soft-deleted doctor still resolves normally.
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed()->withDefault(fn (Doctor $doctor) => $doctor->forceFill(['name' => __('Doctor not available')]));
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
