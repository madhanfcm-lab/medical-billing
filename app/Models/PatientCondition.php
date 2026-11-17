<?php

namespace App\Models;

use App\Enums\ConditionStatus;
use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An existing medical condition (diabetes, hypertension...). */
class PatientCondition extends Model
{
    use IsPatientRecord, SoftDeletes;

    protected $fillable = ['name', 'status', 'diagnosed_on', 'notes'];

    protected function casts(): array
    {
        return ['status' => ConditionStatus::class, 'diagnosed_on' => 'date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
