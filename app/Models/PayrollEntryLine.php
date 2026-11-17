<?php

namespace App\Models;

use App\Enums\PayrollCalcType;
use App\Enums\PayrollComponentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** A snapshot line on a payslip. Lines can only be added, changed or removed while the entry is a draft. */
class PayrollEntryLine extends Model
{
    public const SOURCE_STRUCTURE = 'structure';

    public const SOURCE_ADJUSTMENT = 'adjustment';

    protected $fillable = ['payroll_entry_id', 'source', 'name', 'kind', 'calc_type', 'rate', 'amount', 'sort'];

    protected static function booted(): void
    {
        $guard = function (PayrollEntryLine $line) {
            $entry = PayrollEntry::withoutGlobalScopes()->find($line->payroll_entry_id);
            if ($entry && $entry->status->isLocked()) {
                throw new LogicException('Lines of approved payroll cannot be changed.');
            }
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    protected function casts(): array
    {
        return ['kind' => PayrollComponentKind::class, 'calc_type' => PayrollCalcType::class, 'rate' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(PayrollEntry::class, 'payroll_entry_id');
    }
}
