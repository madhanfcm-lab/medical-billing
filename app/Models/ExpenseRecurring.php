<?php

namespace App\Models;

use App\Enums\ExpenseFrequency;
use App\Enums\PaymentMode;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A schedule that generates an expense (as "submitted", awaiting approval) each period. See ExpenseRecurringService. */
class ExpenseRecurring extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $table = 'expense_recurrings';

    protected $fillable = ['expense_category_id', 'title', 'payee', 'amount', 'payment_method', 'description', 'frequency', 'start_date', 'end_date', 'is_active'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_method' => PaymentMode::class,
            'frequency' => ExpenseFrequency::class,
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'next_due_date' => 'date:Y-m-d',
            'last_generated_on' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function auditLabel(): string
    {
        return $this->title;
    }

    public function auditEvent(array $changes): string
    {
        return array_key_exists('is_active', $changes) && count($changes) <= 2 ? ($this->is_active ? 'resumed' : 'paused') : 'updated';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'expense_recurring_id');
    }
}
