<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Reports\ReportFilters;
use App\Reports\ReportResult;
use App\Reports\ReportSection;
use Illuminate\Support\Carbon;

/**
 * GST reports from saved invoices (accrual basis: by invoice date; cancelled invoices are left out).
 * Every figure comes from GstBreakdown, which only reads stored amounts, so the reports always add up to the invoices' own totals.
 * These are accountant aids: they are NOT GST returns and nothing here is filed or validated with the GST portal.
 */
class GstReportService
{
    /** Order of the sections in the result; also the names accepted by the CSV export. */
    public const SECTIONS = ['monthly', 'rates', 'hsn', 'exempt', 'invoices', 'register'];

    private const TAX_KEYS = ['taxable', 'cgst', 'sgst', 'igst', 'tax'];

    public function __construct(private readonly GstBreakdown $breakdown) {}

    public function build(GstPeriod $period, ?int $doctorId = null, ?int $limit = null): ReportResult
    {
        $clinicState = GstBreakdown::clinicState();
        $filters = new ReportFilters($period->from, $period->to, doctorId: $doctorId);

        $invoices = [];   // one entry per invoice
        $lines = [];      // one entry per invoice x (HSN/SAC, rate)
        Invoice::query()->tap(fn ($q) => $filters->period($q, 'invoice_date'))
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->with(['items.service', 'patient:id,uhid,name'])
            ->chunkById(300, function ($chunk) use (&$invoices, &$lines, $clinicState) {
                foreach ($chunk as $invoice) {
                    $b = $this->breakdown->forInvoice($invoice, $clinicState);
                    $date = $invoice->invoice_date->toDateString();
                    $head = ['number' => $invoice->invoice_number, 'date' => $date, 'patient' => $this->defuse($invoice->patient?->name ?? '—'),
                        'place' => $b['place'] === null ? '—' : $b['place'].' '.$b['place_name'],
                        'supply' => $b['supply'] === GstBreakdown::INTER ? 'Inter-state (IGST)' : 'Intra-state (CGST+SGST)', 'month' => substr($date, 0, 7)];
                    $invoices[] = $head + ['taxable' => $b['taxable'], 'exempt' => $b['exempt'], 'cgst' => $b['cgst'], 'sgst' => $b['sgst'],
                        'igst' => $b['igst'], 'tax' => $b['tax'], 'total' => to_paise($invoice->grand_total)];
                    foreach ($b['rows'] as $r) {
                        $lines[] = $head + $r;
                    }
                }
            });
        // chunkById walks by id; reports read in date order
        usort($invoices, fn ($a, $b) => [$a['date'], $a['number']] <=> [$b['date'], $b['number']]);
        usort($lines, fn ($a, $b) => [$a['date'], $a['number'], $a['rate']] <=> [$b['date'], $b['number'], $b['rate']]);

        $cancelled = Invoice::query()->tap(fn ($q) => $filters->period($q, 'invoice_date'))
            ->where('status', InvoiceStatus::Cancelled->value)->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))->count();

        $sum = fn (array $rows, string $k) => array_sum(array_column($rows, $k));
        $money = function (array $row): array {   // integer paise -> "0.00" (the invoice count is a plain integer)
            foreach ($row as $k => $v) {
                $row[$k] = is_int($v) && $k !== 'count' ? from_paise($v) : $v;
            }

            return $row;
        };
        $totalOf = fn (array $rows) => array_combine(self::TAX_KEYS, array_map(fn ($k) => $sum($rows, $k), self::TAX_KEYS));

        // monthly
        $monthly = [];
        foreach ($period->months() as $ym) {
            $monthly[$ym] = ['month' => Carbon::parse($ym.'-01')->format('M Y'), 'count' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'tax' => 0, 'total' => 0];
        }
        foreach ($invoices as $i) {
            $monthly[$i['month']]['count']++;
            foreach ([...self::TAX_KEYS, 'total'] as $k) {
                $monthly[$i['month']][$k] += $i[$k];
            }
        }

        // by rate, by HSN/SAC + rate
        $group = function (bool $withHsn) use ($lines) {
            $g = [];
            foreach ($lines as $l) {
                $key = ($withHsn ? ($l['hsn'] ?? '').'|' : '').$l['rate'];
                $g[$key] ??= ['hsn' => $l['hsn'], 'rate' => $l['rate']] + array_fill_keys(self::TAX_KEYS, 0);
                foreach (self::TAX_KEYS as $k) {
                    $g[$key][$k] += $l[$k];
                }
            }
            $g = array_values($g);
            usort($g, fn ($a, $b) => [(float) $a['rate'], (string) $a['hsn']] <=> [(float) $b['rate'], (string) $b['hsn']]);

            return $g;
        };
        $exempt = array_values(array_filter($lines, fn ($l) => (float) $l['rate'] === 0.0));

        $tax = fn () => [$this->c('taxable', 'Taxable value', 'money'), $this->c('cgst', 'CGST', 'money'), $this->c('sgst', 'SGST', 'money'), $this->c('igst', 'IGST', 'money'), $this->c('tax', 'Total tax', 'money')];
        $cut = fn (array $rows) => $limit === null ? $rows : array_slice($rows, 0, $limit);
        $hsn = fn (?string $h) => $h ?: 'Not set';
        $rate = fn (string $r) => $r.'%';
        $none = 'No invoices in this period.';

        $sections = [
            new ReportSection('Monthly GST summary', [$this->c('month', 'Month'), $this->c('count', 'Invoices', 'int'), ...$tax(), $this->c('total', 'Invoice value', 'money')],
                array_map($money, array_values($monthly)),
                $money(['month' => 'Total', 'count' => count($invoices), 'total' => $sum($invoices, 'total')] + $totalOf($lines)), null, $none),
            new ReportSection('Rate-wise summary', [$this->c('rate', 'GST rate'), ...$tax()],
                array_map(fn ($r) => $money(['rate' => $rate($r['rate'])] + $r), $group(false)), $money(['rate' => 'Total'] + $totalOf($lines)), null, $none),
            new ReportSection('HSN / SAC-wise summary', [$this->c('hsn', 'HSN / SAC'), $this->c('rate', 'GST rate'), ...$tax()],
                array_map(fn ($r) => $money(['hsn' => $hsn($r['hsn']), 'rate' => $rate($r['rate'])] + $r), $group(true)), $money(['hsn' => 'Total'] + $totalOf($lines)), null, $none),
            new ReportSection('Tax-exempt / nil-rated lines (0% GST)', [$this->c('number', 'Invoice'), $this->c('date', 'Date', 'date'), $this->c('patient', 'Patient'), $this->c('hsn', 'HSN / SAC'), $this->c('taxable', 'Value', 'money')],
                array_map(fn ($l) => $money(['hsn' => $hsn($l['hsn'])] + $l), $cut($exempt)), $money(['number' => 'Total', 'taxable' => $sum($exempt, 'taxable')]), count($exempt), 'No zero-rated lines in this period.'),
            new ReportSection('Invoice-wise tax breakdown', [$this->c('number', 'Invoice'), $this->c('date', 'Date', 'date'), $this->c('patient', 'Patient'), $this->c('place', 'Place of supply'), $this->c('supply', 'Supply type'),
                $this->c('taxable', 'Taxable value', 'money'), $this->c('exempt', 'of which 0% GST', 'money'), $this->c('cgst', 'CGST', 'money'), $this->c('sgst', 'SGST', 'money'), $this->c('igst', 'IGST', 'money'), $this->c('tax', 'Total tax', 'money'), $this->c('total', 'Invoice total', 'money')],
                array_map($money, $cut($invoices)),
                $money(['number' => 'Total', 'exempt' => $sum($invoices, 'exempt'), 'total' => $sum($invoices, 'total')] + $totalOf($lines)), count($invoices), $none),
            new ReportSection('Tax register (invoice x HSN/SAC x rate)', [$this->c('number', 'Invoice'), $this->c('date', 'Date', 'date'), $this->c('patient', 'Patient'), $this->c('place', 'Place of supply'), $this->c('hsn', 'HSN / SAC'), $this->c('rate', 'GST rate'), ...$tax()],
                array_map(fn ($l) => $money(['hsn' => $hsn($l['hsn']), 'rate' => $rate($l['rate'])] + $l), $cut($lines)), $money(['number' => 'Total'] + $totalOf($lines)), count($lines), $none),
        ];

        $m = fn (int $paise) => from_paise($paise);
        $summary = [
            ReportResult::figure('Invoices', count($invoices)),
            ReportResult::figure('Taxable value', $m($sum($lines, 'taxable')), 'money'),
            ReportResult::figure('CGST', $m($sum($lines, 'cgst')), 'money'),
            ReportResult::figure('SGST', $m($sum($lines, 'sgst')), 'money'),
            ReportResult::figure('IGST', $m($sum($lines, 'igst')), 'money'),
            ReportResult::figure('Total GST', $m($sum($lines, 'tax')), 'money'),
            ReportResult::figure('0% GST (exempt / nil-rated) value', $m($sum($exempt, 'taxable')), 'money'),
            ReportResult::figure('Invoice value', $m($sum($invoices, 'total')), 'money'),
            ReportResult::figure('Cancelled (excluded)', $cancelled),
            ReportResult::figure('Lines without HSN/SAC', count(array_filter($lines, fn ($l) => $l['hsn'] === null))),
        ];

        $subtitle = array_filter([$doctorId ? 'Doctor: '.Doctor::withTrashed()->find($doctorId)?->name : null, $period->label()]);

        return new ReportResult('GST summary', implode(' · ', $subtitle), $summary, $sections);
    }

    /** A name typed by staff must never be read by Excel as a formula. */
    private function defuse(string $text): string
    {
        return in_array($text[0] ?? '', ['=', '+', '-', '@'], true) ? "'".$text : $text;
    }

    private function c(string $key, string $label, string $type = 'text'): array
    {
        return ReportSection::column($key, $label, $type);
    }
}
