<?php

namespace App\Reports;

use App\Enums\PaymentMode;
use App\Services\FinancialMetrics;

class PaymentMethodReport extends AbstractReport
{
    public function __construct(private readonly FinancialMetrics $metrics) {}

    public function key(): string
    {
        return 'payment-methods';
    }

    public function title(): string
    {
        return 'Payment Methods';
    }

    public function description(): string
    {
        return 'How patients pay: receipts, amount and share of the total for cash, UPI, card, bank transfer and cheque, split into invoice payments and EMI payments.';
    }

    public function icon(): string
    {
        return 'bi-wallet2';
    }

    public function filters(): array
    {
        return ['period', 'doctor'];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $modes = $this->metrics->collectedByMode($f);
        $split = $this->metrics->collectedByModeAndType($f);
        $total = array_sum(array_column($modes, 'paise'));
        $count = array_sum(array_column($modes, 'n'));

        $rows = array_map(fn (array $m) => [
            'mode' => PaymentMode::from($m['mode'])->label(), 'n' => $m['n'],
            'invoice' => from_paise($split[$m['mode']]['invoice'] ?? 0), 'emi' => from_paise($split[$m['mode']]['emi'] ?? 0),
            'total' => from_paise($m['paise']), 'share' => $total > 0 ? number_format($m['paise'] / $total * 100, 1).'%' : '0.0%',
        ], $modes);

        $totals = ['mode' => 'Total', 'n' => $count, 'invoice' => $this->sumMoney(array_column($rows, 'invoice')), 'emi' => $this->sumMoney(array_column($rows, 'emi')), 'total' => from_paise($total), 'share' => $total > 0 ? '100.0%' : '0.0%'];

        return $this->result($f->doctorId ? 'Doctor filter applied' : '', $f, [
            ReportResult::figure('Total collected', from_paise($total), 'money'),
            ReportResult::figure('Receipts', $count),
            ReportResult::figure('Modes used', count($modes)),
            ReportResult::figure('Top mode', $rows[0]['mode'] ?? '—', 'text'),
        ], [new ReportSection('By payment method', [
            $this->col('mode', 'Mode'), $this->col('n', 'Receipts', 'int'), $this->col('invoice', 'Invoice payments', 'money'), $this->col('emi', 'EMI payments', 'money'),
            $this->col('total', 'Total', 'money'), $this->col('share', 'Share'),
        ], $rows, $totals)]);
    }
}
