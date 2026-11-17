<?php

namespace App\Reports;

class ExpenseRegisterReport extends ExpenseReport
{
    public function key(): string
    {
        return 'expenses';
    }

    public function title(): string
    {
        return 'Expenses';
    }

    public function description(): string
    {
        return 'Every approved expense in the period with category, payee, branch and payment method. Drafts, submitted and rejected entries are not included.';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $query = $this->expenses->approved($f)->with(['category:id,name', 'branch:id,name'])->orderBy('expenses.expense_date')->orderBy('expenses.id');
        [$rows, $total] = $this->limited($query, $limit);
        $paise = $this->expenses->total($f);

        $data = $rows->map(fn ($e) => [
            'date' => $e->expense_date->toDateString(), 'category' => $e->category?->name, 'payee' => $e->payee, 'reference' => $e->reference_no,
            'description' => $e->description, 'branch' => $e->branch?->name, 'method' => $e->payment_method->label(), 'amount' => $e->amount,
        ])->all();

        return $this->result(self::BASIS, $f, [
            ReportResult::figure('Total approved expenses', from_paise($paise), 'money'),
            ReportResult::figure('Expenses', $total),
        ], [new ReportSection('Approved expenses', [
            $this->col('date', 'Date', 'date'), $this->col('category', 'Category'), $this->col('payee', 'Payee'), $this->col('reference', 'Reference'),
            $this->col('description', 'Description'), $this->col('branch', 'Branch'), $this->col('method', 'Paid by'), $this->col('amount', 'Amount', 'money'),
        ], $data, ['date' => 'Total', 'amount' => from_paise($paise)], $total)]);
    }
}
