<?php

namespace App\Models;

use App\Enums\DentalNoteType;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated clinical note (treatment, diagnosis or procedure). Append-only. */
class DentalNote extends Model
{
    use BelongsToBranch, TracksUser;

    protected $fillable = ['patient_id', 'dental_plan_id', 'dental_plan_item_id', 'visit_id', 'doctor_id', 'type', 'tooth', 'body', 'noted_on'];

    protected function casts(): array
    {
        return ['type' => DentalNoteType::class, 'noted_on' => 'date:Y-m-d'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DentalPlan::class, 'dental_plan_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(DentalPlanItem::class, 'dental_plan_item_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
