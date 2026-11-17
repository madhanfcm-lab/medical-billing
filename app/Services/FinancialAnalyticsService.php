<?php

namespace App\Services;

use App\Analytics\AnalyticsCard;
use App\Analytics\AnalyticsChart;
use App\Analytics\AnalyticsPeriod;
use App\Analytics\AnalyticsRegistry;
use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Models\Branch;
use App\Models\Doctor;
use App\Reports\ReportFilters;
use Illuminate\Support\Carbon;

/**
 * Assembles the financial dashboard payload (cards, charts, contributor sections) from FinancialMetrics.
 * It performs no money arithmetic of its own beyond summing paise that the metrics already returned.
 */
class FinancialAnalyticsService
{
    private const COLOURS = ['teal' => '#0d9488', 'blue' => '#2563eb', 'amber' => '#f59e0b', 'violet' => '#7c3aed', 'slate' => '#64748b', 'red' => '#dc2626', 'green' => '#16a34a'];

    private const MODE_COLOURS = ['cash' => '#0d9488', 'upi' => '#2563eb', 'card' => '#f59e0b', 'bank_transfer' => '#7c3aed', 'cheque' => '#64748b'];

    public function __construct(private readonly FinancialMetrics $metrics) {}

    /** Filters for the metrics: the chosen period and doctor (branch scope comes from the signed-in branch). */
    public function filters(AnalyticsPeriod $period, ?int $doctorId): ReportFilters
    {
        return new ReportFilters($period->from, $period->to, doctorId: $doctorId);
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(AnalyticsPeriod $period, ?int $doctorId = null, ?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $f = $this->filters($period, $doctorId);

        $charts = [
            $this->dailyChart($f, $period),
            $this->monthlyChart($doctorId, $today),
            $this->yearlyChart($doctorId, $today),
            $this->methodChart($f),
            $this->outstandingChart($f),
            $this->branchChart($f),
            $this->doctorChart($f),
            $this->patientsChart($f),
            $this->appointmentsChart($f),
        ];

        return [
            'period' => ['preset' => $period->preset, 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString(), 'label' => $period->label(), 'days' => $period->days()],
            'doctor_id' => $doctorId,
            'snapshot' => array_map(fn (AnalyticsCard $c) => $c->toArray(), $this->collectionSnapshot($doctorId, $today)),
            'cards' => array_map(fn (AnalyticsCard $c) => $c->toArray(), $this->cards($f, $doctorId)),
            'methods' => $this->methodRows($f),
            'charts' => array_map(fn (AnalyticsChart $c) => $c->toArray(), $charts),
            'sections' => $this->contributorSections($f),
        ];
    }

    // --- cards -----------------------------------------------------------------------------------------------

    /** Collection today / yesterday / this week / this month / this year, independent of the chosen period. @return list<AnalyticsCard> */
    private function collectionSnapshot(?int $doctorId, Carbon $today): array
    {
        $windows = [
            ['today', "Today's collection", $today, $today],
            ['yesterday', "Yesterday's collection", $today->copy()->subDay(), $today->copy()->subDay()],
            ['week', "This week's collection", $today->copy()->startOfWeek(), $today],
            ['month', "This month's collection", $today->copy()->startOfMonth(), $today],
            ['year', "This year's collection", $today->copy()->startOfYear(), $today],
        ];

        return array_map(fn (array $w) => AnalyticsCard::money('collected_'.$w[0], $w[1], $this->metrics->collected(new ReportFilters($w[2], $w[3], doctorId: $doctorId)), 'success', 'bi-cash-coin'), $windows);
    }

    /** @return list<AnalyticsCard> */
    private function cards(ReportFilters $f, ?int $doctorId): array
    {
        $inv = $this->metrics->invoiceTotals($f);
        $status = $this->metrics->invoiceStatusBreakdown($f);
        $outstanding = $this->metrics->outstanding($doctorId);
        $overdue = $this->metrics->overdueEmi($doctorId);
        $byType = $this->metrics->collectedByType($f);
        $collected = $byType['invoice']['paise'] + $byType['emi']['paise'];
        $period = ['from' => $f->from->toDateString(), 'to' => $f->to->toDateString()];

        return [
            AnalyticsCard::money('billed', 'Total billed', $inv['billed'], 'primary', 'bi-receipt', $inv['n'].' invoices dated in the period, cancelled excluded', route('reports.show', ['report' => 'invoices'] + $period)),
            AnalyticsCard::money('collected', 'Total collected', $collected, 'success', 'bi-cash-stack', $this->metrics->receiptCount($f).' receipts in the period', route('reports.show', ['report' => 'payments'] + $period)),
            AnalyticsCard::money('outstanding', 'Outstanding now', $outstanding['total'], 'danger', 'bi-hourglass-split', 'All unpaid invoice balances + stand-alone EMI, as of today', route('reports.show', 'outstanding-dues')),
            AnalyticsCard::money('invoice_balance', 'Unpaid on period invoices', $inv['balance'], 'warning', 'bi-exclamation-circle', 'Still due on the invoices dated in the period'),
            AnalyticsCard::count('unpaid_invoices', 'Unpaid invoices', $status[InvoiceStatus::Unpaid->value]['n'], 'danger', 'bi-x-circle', 'Nothing paid yet. Balance '.money(from_paise($status[InvoiceStatus::Unpaid->value]['balance']))),
            AnalyticsCard::count('partial_invoices', 'Partially paid invoices', $status[InvoiceStatus::PartiallyPaid->value]['n'], 'warning', 'bi-pie-chart', 'Balance '.money(from_paise($status[InvoiceStatus::PartiallyPaid->value]['balance']))),
            AnalyticsCard::money('overdue', 'Overdue EMI', $overdue['paise'], 'danger', 'bi-alarm', $overdue['n'].' instalments past due (invoices have no due date)', route('emi-plans.dues')),
            AnalyticsCard::money('emi_collected', 'EMI collections', $byType['emi']['paise'], 'info', 'bi-calendar2-check', $byType['emi']['n'].' EMI receipts incl. down payments', route('reports.show', ['report' => 'emi'])),
            AnalyticsCard::money('emi_outstanding', 'EMI outstanding', $this->metrics->emiOutstanding($doctorId), 'info', 'bi-calendar2-x', 'Open plans; the invoice-linked part is already inside Outstanding'),
            AnalyticsCard::money('discounts', 'Discounts given', $inv['discount'], 'secondary', 'bi-percent', 'Bill-level discount; line discounts '.money(from_paise($this->metrics->lineDiscounts($f))).' are already deducted from billed amounts'),
        ];
    }

    /** @return list<array{mode: string, label: string, n: int, amount: string, share: float}> */
    private function methodRows(ReportFilters $f): array
    {
        $rows = $this->metrics->collectedByMode($f);
        $total = array_sum(array_column($rows, 'paise'));

        return array_map(fn (array $r) => [
            'mode' => $r['mode'], 'label' => PaymentMode::from($r['mode'])->label(), 'n' => $r['n'], 'amount' => from_paise($r['paise']),
            'share' => $total > 0 ? round($r['paise'] / $total * 100, 1) : 0.0,
        ], $rows);
    }

    // --- charts ----------------------------------------------------------------------------------------------

    private function dailyChart(ReportFilters $f, AnalyticsPeriod $period): AnalyticsChart
    {
        $byDay = $this->metrics->collectedByDay($f);
        $labels = $data = [];
        for ($d = $period->from->copy(); $d->lte($period->to); $d->addDay()) {
            $labels[] = $d->format('d-m');
            $data[] = $byDay[$d->toDateString()] ?? 0;
        }

        return new AnalyticsChart('daily_revenue', 'Daily revenue (collected)', 'line', $labels, [['label' => 'Collected', 'data' => $data, 'color' => self::COLOURS['teal']]],
            note: 'Receipts by payment date for '.$period->label(), width: 'full');
    }

    private function monthlyChart(?int $doctorId, Carbon $today): AnalyticsChart
    {
        $from = $today->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $byDay = $this->metrics->collectedByDay(new ReportFilters($from, $today, doctorId: $doctorId));
        $buckets = [];
        for ($m = $from->copy(); $m->lte($today); $m->addMonthNoOverflow()) {
            $buckets[$m->format('Y-m')] = 0;
        }
        foreach ($byDay as $day => $paise) {
            $buckets[substr($day, 0, 7)] += $paise;
        }

        return new AnalyticsChart('monthly_revenue', 'Monthly revenue (collected)', 'bar', array_map(fn ($k) => Carbon::parse($k.'-01')->format('M y'), array_keys($buckets)),
            [['label' => 'Collected', 'data' => array_values($buckets), 'color' => self::COLOURS['blue']]], note: 'Last 12 months, whatever the period filter says');
    }

    private function yearlyChart(?int $doctorId, Carbon $today): AnalyticsChart
    {
        $from = $today->copy()->startOfYear()->subYears(4);
        $byDay = $this->metrics->collectedByDay(new ReportFilters($from, $today, doctorId: $doctorId));
        $buckets = [];
        for ($y = (int) $from->format('Y'); $y <= (int) $today->format('Y'); $y++) {
            $buckets[(string) $y] = 0;
        }
        foreach ($byDay as $day => $paise) {
            $buckets[substr($day, 0, 4)] += $paise;
        }

        return new AnalyticsChart('yearly_revenue', 'Yearly revenue (collected)', 'bar', array_map('strval', array_keys($buckets)),
            [['label' => 'Collected', 'data' => array_values($buckets), 'color' => self::COLOURS['violet']]], note: 'Calendar years (Jan to Dec), last 5, whatever the period filter says');
    }

    private function methodChart(ReportFilters $f): AnalyticsChart
    {
        $rows = $this->metrics->collectedByMode($f);

        return new AnalyticsChart('payment_methods', 'Payment methods', 'doughnut',
            array_map(fn ($r) => PaymentMode::from($r['mode'])->label(), $rows),
            [['label' => 'Collected', 'data' => array_column($rows, 'paise'), 'color' => array_map(fn ($r) => self::MODE_COLOURS[$r['mode']] ?? self::COLOURS['slate'], $rows)]],
            note: 'Share of receipts in the period');
    }

    private function outstandingChart(ReportFilters $f): AnalyticsChart
    {
        $inv = $this->metrics->invoiceTotals($f);

        return new AnalyticsChart('outstanding_vs_collected', 'Outstanding vs collected', 'doughnut', ['Paid so far', 'Still outstanding'],
            [['label' => 'Invoices dated in the period', 'data' => [$inv['paid'], $inv['balance']], 'color' => [self::COLOURS['green'], self::COLOURS['red']]]],
            note: 'Invoices dated in the period: paid so far vs balance still due');
    }

    private function branchChart(ReportFilters $f): AnalyticsChart
    {
        $billed = $this->metrics->invoicesByBranch($f);
        $collected = $this->metrics->collectedByBranch($f);
        $ids = array_values(array_unique([...array_keys($billed), ...array_keys($collected)]));
        $names = Branch::query()->whereIn('id', $ids)->pluck('name', 'id');
        usort($ids, fn ($a, $b) => ($billed[$b]['billed'] ?? 0) <=> ($billed[$a]['billed'] ?? 0));

        return new AnalyticsChart('branch_performance', 'Branch performance', 'bar', array_map(fn ($id) => $names[$id] ?? 'Branch #'.$id, $ids), [
            ['label' => 'Billed', 'data' => array_map(fn ($id) => $billed[$id]['billed'] ?? 0, $ids), 'color' => self::COLOURS['blue']],
            ['label' => 'Collected', 'data' => array_map(fn ($id) => $collected[$id]['paise'] ?? 0, $ids), 'color' => self::COLOURS['teal']],
        ], note: 'Billed = invoices dated in the period; collected = receipts in the period');
    }

    private function doctorChart(ReportFilters $f): AnalyticsChart
    {
        $rows = $this->metrics->invoicesByDoctor($f)->sortByDesc(fn ($r) => to_paise($r->billed))->take(10);
        $names = Doctor::withTrashed()->whereIn('id', $rows->keys()->filter())->pluck('name', 'id');

        return new AnalyticsChart('doctor_performance', 'Doctor performance', 'bar', $rows->keys()->map(fn ($id) => $id === 0 ? 'No doctor' : ($names[$id] ?? 'Doctor #'.$id))->all(), [
            ['label' => 'Billed', 'data' => $rows->map(fn ($r) => to_paise($r->billed))->values()->all(), 'color' => self::COLOURS['blue']],
            ['label' => 'Paid so far', 'data' => $rows->map(fn ($r) => to_paise($r->paid))->values()->all(), 'color' => self::COLOURS['teal']],
        ], note: 'Top 10 by billed; paid so far = paid against those invoices (invoice basis, as in the Doctor-wise Revenue report)');
    }

    private function patientsChart(ReportFilters $f): AnalyticsChart
    {
        $p = $this->metrics->newVsReturning($f);

        return new AnalyticsChart('new_vs_returning', 'New vs returning patients', 'doughnut', ['New', 'Returning'],
            [['label' => 'Patients', 'data' => [$p['new'], $p['returning']], 'color' => [self::COLOURS['teal'], self::COLOURS['violet']]]], money: false,
            note: 'Distinct patients with a visit in the period; new = no earlier visit');
    }

    private function appointmentsChart(ReportFilters $f): AnalyticsChart
    {
        $counts = $this->metrics->appointmentsByStatus($f);
        $cases = AppointmentStatus::cases();

        return new AnalyticsChart('appointment_stats', 'Appointments', 'bar', array_map(fn ($s) => $s->label(), $cases),
            [['label' => 'Appointments', 'data' => array_map(fn ($s) => $counts[$s->value] ?? 0, $cases), 'color' => array_map(fn ($s) => $s->color(), $cases)]], money: false,
            note: 'By appointment date and status');
    }

    // --- extension seam --------------------------------------------------------------------------------------

    /** @return list<array{key: string, title: string, cards: list<array>, charts: list<array>}> */
    private function contributorSections(ReportFilters $f): array
    {
        $sections = [];
        foreach (AnalyticsRegistry::contributors() as $c) {
            if ($c->permission() !== null && ! auth()->user()?->can($c->permission())) {
                continue;
            }
            $sections[] = [
                'key' => $c->key(), 'title' => $c->title(),
                'cards' => array_map(fn (AnalyticsCard $x) => $x->toArray(), $c->cards($f)),
                'charts' => array_map(fn (AnalyticsChart $x) => $x->toArray(), $c->charts($f)),
            ];
        }

        return $sections;
    }
}
