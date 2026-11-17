<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentMode;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One recorded expense. Branch and organization scoped. Only status Approved counts in the reports and the profit and loss.
 *
 * Workflow columns (status, submitted_*, reviewed_*, receipt_*, source_*) are NOT mass assignable: they change only through
 * ExpenseService, so a form can never approve its own entry.
 *
 * source_type / source_id: optional generic link to the record an expense was made from (for example an inventory
 * purchase). Nothing in this module sets them; a later module may, see docs/phase-6-expenses.md.
 */
class Expense extends Model
{
    use Auditable, BelongsToBranch, SoftDeletes, TracksUser;

    protected $fillable = ['expense_category_id', 'expense_date', 'amount', 'payment_method', 'payee', 'reference_no', 'description'];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'payment_method' => PaymentMode::class,
            'status' => ExpenseStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function auditLabel(): string
    {
        return money($this->amount).' · '.($this->category?->name ?? 'Expense #'.$this->getKey());
    }

    public function auditEvent(array $changes): string
    {
        if (! array_key_exists('status', $changes)) {
            return 'updated';
        }

        return match ($changes['status']) {
            ExpenseStatus::Submitted->value => 'submitted',
            ExpenseStatus::Approved->value => 'approved',
            ExpenseStatus::Rejected->value => 'rejected',
            default => 'approval reversed',   // back to draft
        };
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('expenses.status', ExpenseStatus::Approved->value);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function recurring(): BelongsTo
    {
        return $this->belongsTo(ExpenseRecurring::class, 'expense_recurring_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function source(): MorphTo
    {
        return $this->morphTo('source', 'source_type', 'source_id');
    }

    public function hasReceipt(): bool
    {
        return filled($this->receipt_path);
    }
}
