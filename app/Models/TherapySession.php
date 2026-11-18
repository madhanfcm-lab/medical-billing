<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One physiotherapy session: pain (0-10) before and after, modalities, exercises given and notes. */
class TherapySession extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['visit_id', 'doctor_id', 'session_date', 'pain_before', 'pain_after', 'modalities', 'exercises', 'notes'];

    protected function casts(): array
    {
        return ['session_date' => 'date:Y-m-d', 'pain_before' => 'integer', 'pain_after' => 'integer', 'session_no' => 'integer', 'modalities' => 'array'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(TherapyPlan::class, 'therapy_plan_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function auditLabel(): string
    {
        return 'session '.$this->session_no.' of plan #'.$this->therapy_plan_id;
    }
}
