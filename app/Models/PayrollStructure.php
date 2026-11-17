<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One dated version of an employee's pay: basic salary plus allowance / deduction lines. */
class PayrollStructure extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['employee_id', 'branch_id', 'effective_from', 'basic_salary', 'notes'];

    protected function casts(): array
    {
        return ['effective_from' => 'date:Y-m-d', 'basic_salary' => 'decimal:2'];
    }

    public function auditLabel(): string
    {
        return ($this->employee?->name ?? 'Employee #'.$this->employee_id).' · from '.format_date($this->effective_from);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollStructureLine::class)->orderBy('sort')->orderBy('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }
}
