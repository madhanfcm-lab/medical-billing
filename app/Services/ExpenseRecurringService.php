<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseRecurring;
use App\Support\CurrentBranch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Recurring expenses: a schedule (start date + frequency + optional end date) that creates one expense per due date.
 *
 * Generated expenses are created as "submitted" (not approved): a recurring rent still needs an approver, so nothing
 * reaches the profit and loss unreviewed. The creator of the schedule is recorded as the submitter.
 *
 * Idempotent: the n-th occurrence date is computed from the start date, the schedule row is locked while it is processed,
 * and a unique index (expense_recurring_id, expense_date) makes a second run (or a race) unable to create a duplicate.
 */
class ExpenseRecurringService
{
    /** Never create more than this many catch-up expenses for one schedule in one run (a schedule started years ago). */
    public const MAX_CATCH_UP = 36;

    /** @param  array<string, mixed>  $data */
    public function create(array $data): ExpenseRecurring
    {
        return DB::transaction(function () use ($data) {
            $recurring = new ExpenseRecurring($data);
            $recurring->generated_count = 0;
            $recurring->next_due_date = $recurring->frequency->occurrence(Carbon::parse($data['start_date']), 0);
            $recurring->save();

            return $recurring;
        });
    }

    /**
     * Changing the dates or frequency of a schedule never rewrites expenses that already exist: the next due date is
     * recalculated from the count already generated.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ExpenseRecurring $recurring, array $data): ExpenseRecurring
    {
        return DB::transaction(function () use ($recurring, $data) {
            $recurring = ExpenseRecurring::query()->lockForUpdate()->findOrFail($recurring->id);
            if ($recurring->generated_count > 0) {
                unset($data['start_date'], $data['frequency']);   // the schedule already produced expenses: its rhythm is fixed
            }
            $recurring->fill($data);
            $this->refreshNext($recurring);
            $recurring->save();

            return $recurring;
        });
    }

    public function setActive(ExpenseRecurring $recurring, bool $active): ExpenseRecurring
    {
        $recurring->update(['is_active' => $active]);

        return $recurring;
    }

    /**
     * Create every expense that is due on or before $asOf, for every active schedule of every clinic (the scheduled
     * command), or only for the given schedule. Returns how many expenses were created.
     */
    public function generateDue(?Carbon $asOf = null, ?ExpenseRecurring $only = null): int
    {
        $asOf = ($asOf ?? today())->copy()->startOfDay();

        $ids = ExpenseRecurring::query()->withoutGlobalScopes()
            ->where('is_active', true)->whereNotNull('next_due_date')->whereDate('next_due_date', '<=', $asOf->toDateString())
            ->when($only, fn ($q) => $q->whereKey($only->getKey()))
            ->orderBy('id')->pluck('id');

        $created = 0;
        foreach ($ids as $id) {
            try {
                $created += DB::transaction(fn () => $this->generateFor($id, $asOf));
            } catch (Throwable $e) {
                // one broken schedule (e.g. its branch is gone) must not stop the others, or other clinics' schedules
                Log::warning('Recurring expense schedule skipped.', ['expense_recurring_id' => $id, 'error' => $e::class.': '.$e->getMessage()]);
            }
        }

        return $created;
    }

    private function generateFor(int $id, Carbon $asOf): int
    {
        $recurring = ExpenseRecurring::query()->withoutGlobalScopes()->lockForUpdate()->find($id);
        if (! $recurring || ! $recurring->is_active) {
            return 0;
        }

        // Work "inside" the schedule's own branch, so the audit lines of what we create belong to the right clinic and branch.
        $current = app(CurrentBranch::class);
        $was = $current->resolved() ? [$current->filterId() ? $current->model() : null, $current->model()] : null;
        $branch = Branch::query()->withoutGlobalScopes()->findOrFail($recurring->branch_id);
        $current->set($branch, $branch);

        try {
            return $this->generateOccurrences($recurring, $asOf);
        } finally {
            $was ? $current->set($was[0], $was[1]) : $current->clear();
        }
    }

    private function generateOccurrences(ExpenseRecurring $recurring, Carbon $asOf): int
    {
        $created = 0;
        $handled = 0;
        while ($handled < self::MAX_CATCH_UP) {
            $due = $recurring->frequency->occurrence($recurring->start_date, $recurring->generated_count);
            if ($due->gt($asOf) || ($recurring->end_date && $due->gt($recurring->end_date))) {
                break;
            }

            // The expense may already exist (an earlier interrupted run, or a deleted one: a deleted occurrence is never regenerated).
            $exists = Expense::query()->withoutGlobalScopes()->withTrashed()
                ->where('expense_recurring_id', $recurring->id)->whereDate('expense_date', $due->toDateString())->exists();
            if (! $exists) {
                $this->makeExpense($recurring, $due);
                $created++;
            }
            $recurring->generated_count++;
            $recurring->last_generated_on = $due;
            $handled++;
        }

        $this->refreshNext($recurring);
        $recurring->saveQuietly();   // bookkeeping only: the expenses created above carry their own audit trail

        return $created;
    }

    private function makeExpense(ExpenseRecurring $recurring, Carbon $date): void
    {
        $expense = new Expense([
            'expense_category_id' => $recurring->expense_category_id, 'expense_date' => $date->toDateString(), 'amount' => $recurring->amount,
            'payment_method' => $recurring->payment_method, 'payee' => $recurring->payee,
            'description' => trim($recurring->title.($recurring->description ? ' - '.$recurring->description : '')),
        ]);
        $expense->forceFill([
            'organization_id' => $recurring->organization_id, 'branch_id' => $recurring->branch_id,
            'status' => ExpenseStatus::Submitted, 'submitted_by' => $recurring->created_by, 'submitted_at' => now(),
            'expense_recurring_id' => $recurring->id, 'created_by' => $recurring->created_by, 'updated_by' => $recurring->created_by,
        ])->save();
    }

    /** next_due_date = the next occurrence not yet handled, or null when finished or past the end date. */
    private function refreshNext(ExpenseRecurring $recurring): void
    {
        $next = $recurring->frequency->occurrence($recurring->start_date, $recurring->generated_count);
        $recurring->next_due_date = $recurring->end_date && $next->gt($recurring->end_date) ? null : $next;
    }
}
