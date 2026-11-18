<?php

namespace App\Services;

use App\Enums\PayrollComponentKind;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\PayrollEntryLine;
use App\Models\PayrollRun;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Support\CurrentBranch;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The payroll workflow: generate -> review -> approve -> (pay each entry) with explicit reversal.
 *
 *  draft     entries can be refreshed from attendance and adjusted
 *  reviewed  checked by someone; can be reopened to draft
 *  approved  frozen. Only paying (creates the salary_payments row) or reversing (needs a reason) is possible
 *  paid      an entry whose salary_payments row exists; the run becomes paid when every entry is settled
 *  reversed  kept for history, no longer counts, and the employee/month can be generated again
 *
 * Generating payroll never records a payment: paying is a separate action (PayrollService::pay).
 */
class PayrollService
{
    public function __construct(private PayrollCalculator $calculator, private PayrollStructureService $structures) {}

    /**
     * Create a draft run with one entry per active employee of the branch who has a salary structure and no live payroll
     * for the month yet. Employees that already have one are left alone, so nobody is ever generated twice.
     *
     * @return array{run: PayrollRun, no_structure: Collection<int, Employee>, already_generated: int}
     */
    public function generate(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $current = app(CurrentBranch::class);
        if ($current->isAll() || $current->filterId() === null) {
            throw ValidationException::withMessages(['payroll' => __('Choose one branch (top bar) before generating payroll: a payroll run belongs to a single branch.')]);
        }
        if ($start->gt(today())) {
            throw ValidationException::withMessages(['month' => __('Payroll cannot be generated for a future month.')]);
        }
        $branchId = $current->filterId();

        try {
            return DB::transaction(function () use ($start, $branchId) {
                // One payroll generation per branch at a time: the second request waits here, then sees the first one's entries and is told
                // they exist. Without this, two requests inserting the same employee and month collide on the unique key and MySQL
                // answers with a deadlock (found by the parallel MySQL check); the retry below remains as a safety net.
                Branch::query()->whereKey($branchId)->lockForUpdate()->first(['id']);

                $employees = Employee::query()->active()->where('branch_id', $branchId)->joinedBy($start->copy()->endOfMonth())->orderBy('name')->get();

                $existing = PayrollEntry::query()->where('period_month', $start->toDateString())->whereNotNull('active_key')
                    ->whereIn('employee_id', $employees->pluck('id'))->pluck('employee_id')->all();
                $todo = $employees->reject(fn (Employee $e) => in_array($e->id, $existing, true));

                $noStructure = collect();
                $ready = [];
                foreach ($todo as $employee) {
                    $structure = $this->structures->applicableFor($employee, $start);
                    $structure ? $ready[] = [$employee, $structure] : $noStructure->push($employee);
                }

                if ($ready === []) {
                    throw ValidationException::withMessages(['payroll' => $employees->isEmpty()
                        ? 'There are no active employees in this branch for '.$start->format('F Y').'.'
                        : ($todo->isEmpty()
                            ? 'Payroll for '.$start->format('F Y').' has already been generated for everyone in this branch.'
                            : 'No one left to generate for '.$start->format('F Y').': set a salary structure for '.$noStructure->pluck('name')->implode(', ').' first.')]);
                }

                $run = PayrollRun::create(['branch_id' => $branchId, 'period_month' => $start->toDateString(), 'status' => PayrollStatus::Draft]);

                foreach ($ready as [$employee, $structure]) {
                    $calc = $this->calculator->calculate($employee, $start, $structure);
                    $lines = $calc['lines'];
                    unset($calc['lines']);
                    $entry = new PayrollEntry($calc + [
                        'payroll_run_id' => $run->id, 'employee_id' => $employee->id, 'payroll_structure_id' => $structure->id,
                        'period_month' => $start->toDateString(), 'status' => PayrollStatus::Draft, 'active_key' => 1,
                    ]);
                    $entry->branch_id = $branchId;
                    $entry->save();
                    foreach ($lines as $line) {
                        $entry->lines()->create($line);
                    }
                    $this->retotal($entry);
                }
                $this->syncTotals($run);

                return ['run' => $run->refresh(), 'no_structure' => $noStructure, 'already_generated' => count($existing)];
            }, 3);   // a transaction that loses a MySQL deadlock is simply run again: it then sees the winner's entries and says "already generated"
        } catch (UniqueConstraintViolationException|DeadlockException) {
            // another request generated the same employee and month between our check and our insert: the database key stopped it
            throw ValidationException::withMessages(['payroll' => __('Payroll for this month was just generated by someone else. Reload the page.')]);
        }
    }

    /** Recalculate a draft entry from today's attendance and structure (adjustments are kept). */
    public function refresh(PayrollEntry $entry): PayrollEntry
    {
        return DB::transaction(function () use ($entry) {
            $entry = $this->lockDraft($entry);
            $employee = $entry->employee;
            $structure = $this->structures->applicableFor($employee, $entry->period_month)
                ?? throw ValidationException::withMessages(['payroll' => $employee->name.' has no salary structure for '.$entry->month_label.'.']);

            $calc = $this->calculator->calculate($employee, $entry->period_month, $structure);
            $lines = $calc['lines'];
            unset($calc['lines'], $calc['total_earnings'], $calc['total_deductions'], $calc['net_pay']);

            $entry->lines()->where('source', PayrollEntryLine::SOURCE_STRUCTURE)->delete();
            $entry->update($calc + ['payroll_structure_id' => $structure->id]);
            foreach ($lines as $line) {
                $entry->lines()->create($line);
            }
            $this->retotal($entry);
            $this->syncTotals($entry->run);

            return $entry->refresh();
        });
    }

    /** A one-off extra earning (bonus, incentive) or deduction (advance recovery) for this month only. */
    public function addAdjustment(PayrollEntry $entry, string $name, PayrollComponentKind $kind, string|float $amount): PayrollEntry
    {
        return DB::transaction(function () use ($entry, $name, $kind, $amount) {
            $entry = $this->lockDraft($entry);
            $entry->lines()->create([
                'source' => PayrollEntryLine::SOURCE_ADJUSTMENT, 'name' => trim($name), 'kind' => $kind->value, 'calc_type' => 'fixed',
                'rate' => $amount, 'amount' => from_paise(to_paise($amount)), 'sort' => 1000 + (int) $entry->lines()->max('sort'),
            ]);
            $this->retotal($entry);
            $this->syncTotals($entry->run);

            return $entry->refresh();
        });
    }

    public function removeAdjustment(PayrollEntry $entry, PayrollEntryLine $line): PayrollEntry
    {
        return DB::transaction(function () use ($entry, $line) {
            $entry = $this->lockDraft($entry);
            if ($line->payroll_entry_id !== $entry->id || $line->source !== PayrollEntryLine::SOURCE_ADJUSTMENT) {
                throw ValidationException::withMessages(['payroll' => __('Only adjustments added to this payslip can be removed.')]);
            }
            $line->delete();
            $this->retotal($entry);
            $this->syncTotals($entry->run);

            return $entry->refresh();
        });
    }

    public function review(PayrollRun $run, User $by): PayrollRun
    {
        return DB::transaction(function () use ($run, $by) {
            $run = $this->lockRun($run, [PayrollStatus::Draft], 'Only a draft payroll can be marked as reviewed.');
            $entries = $this->liveEntries($run);
            if ($entries->isEmpty()) {
                throw ValidationException::withMessages(['payroll' => __('This payroll has no entries to review.')]);
            }
            foreach ($entries as $entry) {
                $entry->update(['status' => PayrollStatus::Reviewed]);
            }
            $run->update(['status' => PayrollStatus::Reviewed, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);

            return $run;
        });
    }

    /** Send a reviewed payroll back to draft so it can be corrected. Approved payroll cannot be reopened (reverse it instead). */
    public function reopen(PayrollRun $run): PayrollRun
    {
        return DB::transaction(function () use ($run) {
            $run = $this->lockRun($run, [PayrollStatus::Reviewed], 'Only a reviewed payroll can be reopened.');
            foreach ($this->liveEntries($run) as $entry) {
                $entry->update(['status' => PayrollStatus::Draft]);
            }
            $run->update(['status' => PayrollStatus::Draft, 'reviewed_by' => null, 'reviewed_at' => null]);

            return $run;
        });
    }

    /** Approve and freeze the figures. Nothing is paid by this. */
    public function approve(PayrollRun $run, User $by): PayrollRun
    {
        return DB::transaction(function () use ($run, $by) {
            $run = $this->lockRun($run, [PayrollStatus::Reviewed], 'Only a reviewed payroll can be approved. Review it first.');
            $entries = $this->liveEntries($run);
            $negative = $entries->filter(fn (PayrollEntry $e) => to_paise($e->net_pay) < 0);
            if ($negative->isNotEmpty()) {
                throw ValidationException::withMessages(['payroll' => 'Net pay is below zero for '.$negative->map(fn ($e) => $e->employee->name)->implode(', ').'. Reopen the payroll and correct the deductions.']);
            }
            foreach ($entries as $entry) {
                $entry->update(['status' => PayrollStatus::Approved]);
            }
            $run->update(['status' => PayrollStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()]);
            $this->settle($run);

            return $run->refresh();
        });
    }

    /**
     * Reverse a whole payroll (draft, reviewed or approved) that has nothing paid in it. Entries stay as history; the
     * employees can then be generated again.
     */
    public function reverseRun(PayrollRun $run, User $by, string $reason): PayrollRun
    {
        return DB::transaction(function () use ($run, $by, $reason) {
            $run = $this->lockRun($run, [PayrollStatus::Draft, PayrollStatus::Reviewed, PayrollStatus::Approved], 'This payroll cannot be reversed.');
            $entries = $this->liveEntries($run);
            if ($entries->contains(fn (PayrollEntry $e) => $e->status === PayrollStatus::Paid)) {
                throw ValidationException::withMessages(['payroll' => __('Some salaries in this payroll are already paid. Reverse the unpaid entries one by one instead.')]);
            }
            foreach ($entries as $entry) {
                $this->markReversed($entry, $by, $reason);
            }
            $run->update(['status' => PayrollStatus::Reversed, 'reversed_by' => $by->id, 'reversed_at' => now(), 'reversal_reason' => $reason]);   // totals stay as they were: they show what was reversed

            return $run;
        });
    }

    /** Reverse one unpaid entry (for example a wrong salary found after approval). A paid entry cannot be reversed. */
    public function reverseEntry(PayrollEntry $entry, User $by, string $reason): PayrollEntry
    {
        return DB::transaction(function () use ($entry, $by, $reason) {
            $entry = PayrollEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if (! in_array($entry->status, [PayrollStatus::Draft, PayrollStatus::Reviewed, PayrollStatus::Approved], true)) {
                throw ValidationException::withMessages(['payroll' => $entry->status === PayrollStatus::Paid
                    ? 'This salary is already paid and cannot be reversed here.'
                    : 'This entry is already reversed.']);
            }
            $this->markReversed($entry, $by, $reason);
            $run = $entry->run()->lockForUpdate()->first();
            if ($this->liveEntries($run)->isEmpty()) {
                $run->update(['status' => PayrollStatus::Reversed, 'reversed_by' => $by->id, 'reversed_at' => now(), 'reversal_reason' => $reason]);
            } else {
                $this->syncTotals($run);
                $this->settle($run);
            }

            return $entry->refresh();
        });
    }

    /**
     * Record that an approved entry's salary was paid: creates the salary_payments row (the one ledger of money paid) and links it.
     * Only an explicit call does this; generating or approving payroll never does.
     *
     * @param  array{payment_date: string, mode: string, reference_no?: ?string, notes?: ?string, confirm_existing?: bool}  $data
     */
    public function pay(PayrollEntry $entry, array $data): PayrollEntry
    {
        return DB::transaction(function () use ($entry, $data) {
            $entry = PayrollEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($entry->status !== PayrollStatus::Approved || $entry->salary_payment_id !== null) {
                throw ValidationException::withMessages(['payroll' => $entry->status === PayrollStatus::Paid ? 'This salary is already marked as paid.' : 'Only approved payroll can be paid.']);
            }
            if ($entry->has_nothing_to_pay) {
                throw ValidationException::withMessages(['payroll' => __('The net pay is zero, so there is nothing to pay.')]);
            }

            $earlier = SalaryPayment::query()->where('employee_id', $entry->employee_id)->whereDate('for_month', $entry->period_month->toDateString())->get();
            if ($earlier->isNotEmpty() && empty($data['confirm_existing'])) {
                throw ValidationException::withMessages(['confirm_existing' => $entry->employee->name.' already has '.money($earlier->sum(fn ($p) => (float) $p->amount)).' recorded as salary paid for '.$entry->month_label.'. Tick the box to confirm this is a further payment.']);
            }

            $payment = new SalaryPayment([
                'employee_id' => $entry->employee_id, 'payment_date' => $data['payment_date'], 'for_month' => $entry->period_month->toDateString(),
                'amount' => $entry->net_pay, 'mode' => $data['mode'], 'reference_no' => $data['reference_no'] ?? null,
                'notes' => trim('Payroll '.$entry->month_label.(filled($data['notes'] ?? null) ? ' · '.$data['notes'] : '')),
            ]);
            $payment->branch_id = $entry->branch_id;
            $payment->save();

            $entry->update(['status' => PayrollStatus::Paid, 'salary_payment_id' => $payment->id, 'paid_at' => now()]);
            $this->settle($entry->run()->lockForUpdate()->first());

            return $entry->refresh();
        });
    }

    // ------------------------------------------------------------------------------------------------------------

    /** The run becomes paid once every live entry is paid (or has nothing to pay). */
    private function settle(PayrollRun $run): void
    {
        if ($run->status !== PayrollStatus::Approved) {
            return;
        }
        $live = $this->liveEntries($run);
        if ($live->isNotEmpty() && $live->every(fn (PayrollEntry $e) => $e->status === PayrollStatus::Paid || ($e->status === PayrollStatus::Approved && $e->has_nothing_to_pay))) {
            $run->update(['status' => PayrollStatus::Paid]);
        }
    }

    private function markReversed(PayrollEntry $entry, User $by, string $reason): void
    {
        $entry->update([
            'status' => PayrollStatus::Reversed, 'active_key' => null,
            'reversed_by' => $by->id, 'reversed_at' => now(), 'reversal_reason' => $reason,
        ]);
    }

    /** @return Collection<int, PayrollEntry> */
    private function liveEntries(PayrollRun $run): Collection
    {
        return PayrollEntry::query()->where('payroll_run_id', $run->id)->where('status', '!=', PayrollStatus::Reversed->value)->with('employee')->orderBy('id')->get();
    }

    private function lockRun(PayrollRun $run, array $allowed, string $message): PayrollRun
    {
        $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
        if (! in_array($run->status, $allowed, true)) {
            throw ValidationException::withMessages(['payroll' => $message]);
        }

        return $run;
    }

    private function lockDraft(PayrollEntry $entry): PayrollEntry
    {
        $entry = PayrollEntry::query()->lockForUpdate()->with('run', 'employee')->findOrFail($entry->id);
        if ($entry->status !== PayrollStatus::Draft) {
            throw ValidationException::withMessages(['payroll' => __('Only draft payroll can be changed. Reopen the payroll (or reverse it, once approved) to correct it.')]);
        }

        return $entry;
    }

    /** Totals of an entry from its lines. */
    private function retotal(PayrollEntry $entry): void
    {
        $earnings = to_paise($entry->earned_basic);
        $deductions = 0;
        foreach ($entry->lines()->get() as $line) {
            $line->kind === PayrollComponentKind::Earning ? $earnings += to_paise($line->amount) : $deductions += to_paise($line->amount);
        }
        $entry->update(['total_earnings' => from_paise($earnings), 'total_deductions' => from_paise($deductions), 'net_pay' => from_paise($earnings - $deductions)]);
    }

    /** Totals of a run from its live entries. */
    private function syncTotals(PayrollRun $run): void
    {
        $live = $this->liveEntries($run);
        $run->update([
            'employee_count' => $live->count(),
            'total_gross' => from_paise($live->sum(fn ($e) => to_paise($e->total_earnings))),
            'total_deductions' => from_paise($live->sum(fn ($e) => to_paise($e->total_deductions))),
            'total_net' => from_paise($live->sum(fn ($e) => to_paise($e->net_pay))),
        ]);
    }
}
