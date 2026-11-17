<?php

namespace App\Models;

use App\Enums\PayrollStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A monthly batch of payroll entries for one branch. Entries are the unit of money; the run is the workflow. */
class PayrollRun extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_month' => 'date:Y-m-d', 'status' => PayrollStatus::class,
            'total_gross' => 'decimal:2', 'total_deductions' => 'decimal:2', 'total_net' => 'decimal:2',
            'reviewed_at' => 'datetime', 'approved_at' => 'datetime', 'reversed_at' => 'datetime',
        ];
    }

    public function auditLabel(): string
    {
        return 'Payroll '.$this->period_month->format('M Y').' · run #'.$this->getKey();
    }

    /** @param  array<string, mixed>  $changes */
    public function auditEvent(array $changes): string
    {
        return isset($changes['status']) ? $this->status->value : 'updated';
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function getMonthLabelAttribute(): string
    {
        return $this->period_month->format('F Y');
    }
}
