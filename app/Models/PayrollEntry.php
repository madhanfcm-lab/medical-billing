<?php

namespace App\Models;

use App\Enums\PayrollStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One employee's pay for one month. A snapshot: once approved, nothing about the figures can change.
 * The only moves out of "approved" are to paid (a salary_payments row is linked) or to reversed (with a reason).
 * The model itself enforces this, so no code path (or stray update) can quietly rewrite approved payroll.
 */
class PayrollEntry extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $guarded = ['id'];

    /** Columns that may change when a locked entry moves to the given status. */
    private const TRANSITION_COLUMNS = [
        'paid' => ['status', 'salary_payment_id', 'paid_at'],
        'reversed' => ['status', 'active_key', 'reversed_by', 'reversed_at', 'reversal_reason'],
    ];

    protected static function booted(): void
    {
        static::updating(function (PayrollEntry $entry) {
            $original = PayrollStatus::from($entry->getRawOriginal('status'));
            if (! $original->isLocked()) {
                return;
            }
            $target = $entry->status->value;
            $allowed = $original === PayrollStatus::Approved ? (self::TRANSITION_COLUMNS[$target] ?? null) : null;
            $changed = array_diff(array_keys($entry->getDirty()), ['updated_at', 'updated_by']);
            if ($allowed === null || array_diff($changed, $allowed) !== []) {
                throw new LogicException("Payroll that is {$original->value} cannot be changed. Reverse it and generate it again.");
            }
        });

        static::deleting(fn () => throw new LogicException('Payroll entries are never deleted. Reverse them instead.'));
    }

    protected function casts(): array
    {
        return [
            'period_month' => 'date:Y-m-d', 'status' => PayrollStatus::class,
            'basic_salary' => 'decimal:2', 'earned_basic' => 'decimal:2', 'total_earnings' => 'decimal:2',
            'total_deductions' => 'decimal:2', 'net_pay' => 'decimal:2', 'payable_days' => 'decimal:1',
            'paid_at' => 'datetime', 'reversed_at' => 'datetime',
        ];
    }

    public function auditLabel(): string
    {
        return ($this->employee?->name ?? 'Employee #'.$this->employee_id).' · '.$this->period_month->format('M Y');
    }

    /** @param  array<string, mixed>  $changes */
    public function auditEvent(array $changes): string
    {
        return isset($changes['status']) ? $this->status->value : 'updated';
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(PayrollStructure::class, 'payroll_structure_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollEntryLine::class)->orderBy('sort')->orderBy('id');
    }

    public function salaryPayment(): BelongsTo
    {
        return $this->belongsTo(SalaryPayment::class)->withTrashed();
    }

    public function getMonthLabelAttribute(): string
    {
        return $this->period_month->format('F Y');
    }

    /** Nothing to pay (net is zero), so the entry is settled once approved. */
    public function getHasNothingToPayAttribute(): bool
    {
        return to_paise($this->net_pay) <= 0;
    }
}
