<?php

namespace App\Models;

use App\Enums\DentalCondition;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use App\Support\DentalNotation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a tooth's history. Never edited or deleted: a wrong entry is voided (kept, struck through, with a reason). */
class DentalFinding extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['patient_id', 'doctor_id', 'visit_id', 'tooth', 'condition', 'surfaces', 'notes', 'recorded_on'];

    protected function casts(): array
    {
        return ['condition' => DentalCondition::class, 'recorded_on' => 'date:Y-m-d', 'voided_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function auditLabel(): string
    {
        return 'Tooth '.$this->tooth.' · '.$this->condition->label();
    }

    public function auditEvent(array $changes): string
    {
        return array_key_exists('voided_at', $changes) ? 'cancelled' : 'updated';
    }

    public function toothName(): string
    {
        return DentalNotation::name($this->tooth);
    }
}
