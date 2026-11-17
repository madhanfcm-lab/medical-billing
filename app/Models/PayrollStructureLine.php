<?php

namespace App\Models;

use App\Enums\PayrollCalcType;
use App\Enums\PayrollComponentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollStructureLine extends Model
{
    protected $fillable = ['payroll_structure_id', 'name', 'kind', 'calc_type', 'value', 'prorate', 'sort'];

    protected function casts(): array
    {
        return [
            'kind' => PayrollComponentKind::class, 'calc_type' => PayrollCalcType::class,
            'value' => 'decimal:2', 'prorate' => 'boolean',
        ];
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(PayrollStructure::class, 'payroll_structure_id');
    }
}
