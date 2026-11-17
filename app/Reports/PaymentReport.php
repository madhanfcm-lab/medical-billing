<?php

namespace App\Reports;

use App\Enums\PaymentMode;
use App\Enums\PaymentType;
use App\Models\Payment;
use App\Services\FinancialMetrics;

class PaymentReport extends AbstractReport
{
    public function __construct(private readonly FinancialMetrics $metrics) {}

    public function key(): string
    {
        return 'payments';
    }

    public function title(): string
    {
        return 'Payments';
    }

    public function description(): string
    {
        return 'Every receipt in the period, one line each: invoice payments, EMI instalments and down payments, with mode, reference and who collected it. Filter by mode or doctor (a doctor\'s payments are those against that doctor\'s invoices).';
    }

    public function icon(): string
    {
        return 'bi-credit-card-2-front';
    }

    public function filters(): array
    {
        return ['period', 'mode', 'doctor'];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $byType = $this->metrics->collectedByType($f);
        $total = from_paise($this->metrics->collected($f));
        $count = $this->metrics->receiptCount($f);

        $typeRows = array_map(fn (PaymentType $t) => ['type' => $t === PaymentType::Emi ? 'EMI (instalments and down payments)' : 'Invoice payments', 'n' => $byType[$t->value]['n'], 'total' => from_paise($byType[$t->value]['paise'])], PaymentType::cases());

        [$rows, $rowTotal] = $this->limited(
            $this->metrics->payments($f)->with(['patient:id,uhid,name', 'invoice:id,invoice_number', 'emiPlan:id,plan_number', 'creator:id,name'])->orderBy('payments.payment_date')->orderBy('payments.id'),
            $limit,
        );

        return $this->result(implode(' · ', array_filter([$f->mode ? 'Mode: '.PaymentMode::from($f->mode)->label() : null, $f->doctorId ? 'Doctor filter applied' : null])), $f, [
            ReportResult::figure('Total collected', $total, 'money'),
            ReportResult::figure('Receipts', $count),
            ReportResult::figure('Invoice payments', from_paise($byType['invoice']['paise']), 'money'),
            ReportResult::figure('EMI payments', from_paise($byType['emi']['paise']), 'money'),
        ], [
            new ReportSection('By payment type', [$this->col('type', 'Type'), $this->col('n', 'Receipts', 'int'), $this->col('total', 'Amount', 'money')], $typeRows, ['type' => 'Total', 'n' => $count, 'total' => $total]),
            new ReportSection('Receipts', [
                $this->col('receipt', 'Receipt'), $this->col('date', 'Date', 'date'), $this->col('patient', 'Patient'), $this->col('against', 'Against'), $this->col('type', 'Type'),
                $this->col('mode', 'Mode'), $this->col('reference', 'Reference'), $this->col('amount', 'Amount', 'money'), $this->col('by', 'Collected by'),
            ], $rows->map(fn (Payment $p) => [
                'receipt' => $p->receipt_number, 'date' => $p->payment_date, 'patient' => $p->patient->name.' ('.$p->patient->uhid.')',
                'against' => $p->emiPlan?->plan_number ?? $p->invoice?->invoice_number ?? '—', 'type' => $p->type === PaymentType::Emi ? 'EMI' : 'Invoice',
                'mode' => $p->mode->label(), 'reference' => $p->reference_no, 'amount' => $p->amount, 'by' => $p->creator?->name ?? 'System',
            ])->all(), ['receipt' => 'Total', 'amount' => $total], $rowTotal),
        ]);
    }
}
