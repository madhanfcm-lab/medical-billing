<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\SalaryPayment;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * THE owner of every expense figure (the way FinancialMetrics owns revenue). Integer PAISE out, branch and organization
 * scope from the models' global scopes.
 *
 * Basis: an expense counts when it is APPROVED, on its expense_date (the day the cost was incurred / paid: the app keeps
 * one date, no separate payable or due date). Draft, submitted and rejected entries are never part of a total here
 * (pending() shows what is still waiting). Salary payments live in their own module and are reported separately
 * (salaryPaid), never mixed into expense totals.
 */
class ExpenseMetrics
{
    /** Inclusive days of the filter on expense_date; half-open (< next day) like FinancialMetrics. */
    private function window(Builder $query, string $column, ReportFilters $f): Builder
    {
        return $query
            ->when($f->from, fn ($q) => $q->where($column, '>=', $f->from->toDateString()))
            ->when($f->to, fn ($q) => $q->where($column, '<', $f->to->copy()->addDay()->toDateString()));
    }

    /** Approved expenses dated in the period: THE eligible set. */
    public function approved(ReportFilters $f): Builder
    {
        return $this->window(Expense::query()->approved(), 'expenses.expense_date', $f);
    }

    /** Expenses in the period in the given statuses (null = every status), for lists and "what is pending". */
    public function withStatus(ReportFilters $f, ?ExpenseStatus $status): Builder
    {
        return $this->window(Expense::query(), 'expenses.expense_date', $f)
            ->when($status, fn ($q) => $q->where('expenses.status', $status->value));
    }

    private function paise(mixed $sum): int
    {
        return to_paise($sum ?? 0);
    }

    public function total(ReportFilters $f): int
    {
        return $this->paise($this->approved($f)->sum('expenses.amount'));
    }

    public function count(ReportFilters $f): int
    {
        return $this->approved($f)->count();
    }

    /** @return array<int, array{n: int, paise: int}> keyed by category id */
    public function byCategory(ReportFilters $f): array
    {
        return $this->grouped($f, 'expenses.expense_category_id');
    }

    /** @return array<int, array{n: int, paise: int}> keyed by branch id */
    public function byBranch(ReportFilters $f): array
    {
        return $this->grouped($f, 'expenses.branch_id');
    }

    /** @return array<string, array{n: int, paise: int}> keyed by PaymentMode value */
    public function byPaymentMethod(ReportFilters $f): array
    {
        return $this->grouped($f, 'expenses.payment_method');
    }

    /** @return array<int|string, array{n: int, paise: int}> */
    private function grouped(ReportFilters $f, string $column): array
    {
        $out = [];
        foreach ($this->approved($f)->selectRaw("{$column} as k, COUNT(*) as n, SUM(expenses.amount) as total")->groupBy($column)->get() as $r) {
            $key = $r->k instanceof \BackedEnum ? $r->k->value : $r->k;
            $out[$key] = ['n' => (int) $r->n, 'paise' => $this->paise($r->total)];
        }

        return $out;
    }

    /** @return array<string, int> "Y-m-d" => paise, only days that have approved expenses */
    public function byDay(ReportFilters $f): array
    {
        $out = [];
        foreach ($this->approved($f)->selectRaw('expenses.expense_date as d, SUM(expenses.amount) as total')->groupBy('expenses.expense_date')->get() as $r) {
            $day = substr((string) $r->d, 0, 10);
            $out[$day] = ($out[$day] ?? 0) + $this->paise($r->total);
        }
        ksort($out);

        return $out;
    }

    /** Totals of everything that is NOT approved yet, by status: the "pending" memo of the profit and loss. @return array<string, array{n: int, paise: int}> */
    public function pending(ReportFilters $f): array
    {
        $out = [];
        foreach ([ExpenseStatus::Draft, ExpenseStatus::Submitted, ExpenseStatus::Rejected] as $s) {
            $r = $this->withStatus($f, $s)->selectRaw('COUNT(*) as n, SUM(expenses.amount) as total')->first();
            $out[$s->value] = ['n' => (int) $r->n, 'paise' => $this->paise($r->total)];
        }

        return $out;
    }

    /**
     * Salary entries (Salary payments module) paid in the period, by payment_date. NOT part of expense totals: shown as a
     * separate line so a clinic that records salary in both places can see and avoid double counting.
     */
    public function salaryPaid(ReportFilters $f): int
    {
        return $this->paise($this->window(SalaryPayment::query(), 'salary_payments.payment_date', $f)->sum('salary_payments.amount'));
    }
}
