<?php

namespace App\Models;

use App\Enums\CarePlanStatus;
use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A treatment or procedure plan with an estimate. Kept in the patient's own clinic and branch; never deleted (it is cancelled). */
class CarePlan extends Model
{
    use IsPatientRecord;

    protected $fillable = ['visit_id', 'doctor_id', 'specialty', 'title', 'notes'];

    protected function casts(): array
    {
        return ['status' => CarePlanStatus::class, 'accepted_on' => 'date:Y-m-d'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CarePlanItem::class)->orderBy('position')->orderBy('id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed()->withDefault(['name' => '—']);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function auditMasked(): array
    {
        return ['notes'];
    }

    public function auditLabel(): string
    {
        return 'care plan "'.$this->title.'"';
    }
}
