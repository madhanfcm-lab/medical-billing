<?php

namespace Tests\Feature;

use App\Analytics\AnalyticsCard;
use App\Analytics\AnalyticsChart;
use App\Analytics\AnalyticsPeriod;
use App\Analytics\AnalyticsRegistry;
use App\Contracts\AnalyticsContributor;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentType;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\EmiInstallment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use App\Services\DashboardService;
use App\Services\EmiPaymentService;
use App\Services\EmiService;
use App\Services\FinancialAnalyticsService;
use App\Services\FinancialMetrics;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 3: financial analytics. "Today" is frozen at Tuesday 2026-11-17 (Asia/Kolkata) so periods are deterministic.
 */
class AnalyticsDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private User $admin;

    private Doctor $docA;

    private Doctor $docB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00', 'Asia/Kolkata'));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'address' => '9 North Road', 'phone' => '0201111111', 'is_active' => true]);
        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        $this->docA = Doctor::factory()->create(['name' => 'Dr. Alpha', 'consultation_fee' => 0]);
        $this->docB = Doctor::factory()->create(['name' => 'Dr. Beta', 'consultation_fee' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AnalyticsRegistry::flush();
        parent::tearDown();
    }

    // --- helpers ------------------------------------------------------------------------------------------------

    private function in(Branch $branch, callable $do): mixed
    {
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    private function patient(Branch $branch): Patient
    {
        return $this->in($branch, fn () => Patient::factory()->create());
    }

    /**
     * An invoice of $price rupees dated $date. $pays = list of [amount, mode, date|null]; the first one is taken at billing.
     *
     * @param  list<array{0: int, 1: string, 2?: ?string}>  $pays
     */
    private function bill(Branch $branch, ?Doctor $doctor, string $date, int $price, array $pays = [], int $discount = 0, ?Patient $patient = null): Invoice
    {
        $patient ??= $this->patient($branch);

        return $this->in($branch, function () use ($doctor, $date, $price, $pays, $discount, $patient) {
            $service = Service::factory()->create(['default_price' => $price, 'gst_percent' => 0]);
            $first = array_shift($pays);
            $invoice = app(InvoiceService::class)->create([
                'patient_id' => $patient->id, 'doctor_id' => $doctor?->id, 'invoice_date' => $date,
                'discount_type' => $discount ? 'amount' : null, 'discount_value' => $discount ?: null, 'discount_reason' => $discount ? 'Loyal' : null,
                'items' => [['service_id' => $service->id, 'quantity' => 1, 'unit_price' => $price, 'discount_amount' => 0, 'gst_percent' => 0]],
                'pay_amount' => $first[0] ?? 0, 'pay_mode' => $first[1] ?? 'cash',
                'pay_reference' => ($first[1] ?? 'cash') === 'cash' ? null : 'REF',
            ]);
            // the first payment is dated with the invoice; pull it to its own date when asked
            if ($first && ! empty($first[2])) {
                Payment::query()->where('invoice_id', $invoice->id)->update(['payment_date' => $first[2]]);
            }
            foreach ($pays as $p) {
                app(PaymentService::class)->collectForInvoice($invoice, ['amount' => $p[0], 'mode' => $p[1], 'reference_no' => $p[1] === 'cash' ? null : 'REF', 'payment_date' => $p[2] ?? $date]);
            }

            return $invoice->refresh();
        });
    }

    /** @return array{0: int, 1: int} paise (invoice-type, emi-type) of every receipt, raw from the table */
    private function rawReceipts(?string $from = null, ?string $to = null): array
    {
        $q = fn (string $type) => (int) round(100 * (float) DB::table('payments')->where('type', $type)
            ->when($from, fn ($x) => $x->where('payment_date', '>=', $from))->when($to, fn ($x) => $x->where('payment_date', '<=', $to))->sum('amount'));

        return [$q('invoice'), $q('emi')];
    }

    private function filters(string $from, string $to, ?int $doctor = null): ReportFilters
    {
        return new ReportFilters(Carbon::parse($from), Carbon::parse($to), doctorId: $doctor);
    }

    private function card(array $data, string $key): mixed
    {
        return collect($data['cards'])->merge($data['snapshot'])->firstWhere('key', $key)['value'] ?? $this->fail("No card {$key}");
    }

    private function chart(array $data, string $key): array
    {
        return collect($data['charts'])->firstWhere('key', $key) ?? $this->fail("No chart {$key}");
    }

    private function dashboard(string $preset = 'this_month', ?int $doctor = null, ?string $from = null, ?string $to = null): array
    {
        return $this->in($this->main, fn () => app(FinancialAnalyticsService::class)->dashboard(AnalyticsPeriod::resolve($preset, $from, $to), $doctor));
    }

    // --- periods ---------------------------------------------------------------------------------------------------

    public function test_presets_resolve_to_the_right_calendar_days(): void
    {
        $today = Carbon::parse('2026-11-17');
        $r = fn (string $p) => AnalyticsPeriod::resolve($p, null, null, $today);
        $range = fn (AnalyticsPeriod $p) => [$p->from->toDateString(), $p->to->toDateString()];

        $this->assertSame(['2026-11-17', '2026-11-17'], $range($r('today')));
        $this->assertSame(['2026-11-16', '2026-11-16'], $range($r('yesterday')));
        $this->assertSame(['2026-11-11', '2026-11-17'], $range($r('last_7_days')));
        $this->assertSame(['2026-10-19', '2026-11-17'], $range($r('last_30_days')));
        $this->assertSame(['2026-11-01', '2026-11-17'], $range($r('this_month')));
        $this->assertSame(['2026-10-01', '2026-10-31'], $range($r('previous_month')));
        $this->assertSame(['2026-01-01', '2026-11-17'], $range($r('this_year')));
        $this->assertSame(['2026-11-01', '2026-11-17'], $range($r('nonsense')), 'unknown presets fall back to this month');
        $this->assertSame(['2026-03-05', '2026-03-09'], $range(AnalyticsPeriod::resolve('custom', '2026-03-05', '2026-03-09', $today)));
        $this->assertSame(['2026-11-01', '2026-11-17'], $range(AnalyticsPeriod::resolve('custom', null, null, $today)), 'custom without dates falls back');
    }

    public function test_previous_month_across_a_year_end_and_on_month_ends(): void
    {
        $range = fn (string $today) => (fn (AnalyticsPeriod $p) => [$p->from->toDateString(), $p->to->toDateString()])(AnalyticsPeriod::resolve('previous_month', null, null, Carbon::parse($today)));

        $this->assertSame(['2026-12-01', '2026-12-31'], $range('2027-01-15'));
        $this->assertSame(['2026-12-01', '2026-12-31'], $range('2027-01-01'));
        $this->assertSame(['2027-02-01', '2027-02-28'], $range('2027-03-31'), 'no overflow from a 31st into a short month');
        $this->assertSame(['2028-02-01', '2028-02-29'], $range('2028-03-31'), 'leap year');
        $this->assertSame(['2026-10-01', '2026-10-31'], $range('2026-11-30'));
    }

    public function test_today_follows_the_clinic_timezone_not_utc(): void
    {
        // 20:00 UTC on 16 Nov is 01:30 on 17 Nov in India
        Carbon::setTestNow(Carbon::parse('2026-11-16 20:00:00', 'UTC')->setTimezone('Asia/Kolkata'));

        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        $this->assertSame('2026-11-17', AnalyticsPeriod::resolve('today')->from->toDateString());
        $this->assertSame('2026-11-16', AnalyticsPeriod::resolve('yesterday')->from->toDateString());
    }

    public function test_date_boundaries_are_inclusive_on_both_ends_and_exclude_the_days_around(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-01', 1000, [[1000, 'cash', '2026-10-31']]);   // day before the period
        $this->bill($this->main, $this->docA, '2026-11-01', 1000, [[100, 'cash', '2026-11-01']]);     // first day
        $this->bill($this->main, $this->docA, '2026-11-01', 1000, [[200, 'cash', '2026-11-30']]);     // last day
        $this->bill($this->main, $this->docA, '2026-11-01', 1000, [[400, 'cash', '2026-12-01']]);     // day after

        $m = app(FinancialMetrics::class);
        $this->in($this->main, function () use ($m) {
            $this->assertSame(30000, $m->collected($this->filters('2026-11-01', '2026-11-30')));
            $this->assertSame(10000, $m->collected($this->filters('2026-11-01', '2026-11-01')));
            $this->assertSame(20000, $m->collected($this->filters('2026-11-30', '2026-11-30')));
            $this->assertSame(0, $m->collected($this->filters('2026-11-02', '2026-11-29')));
        });
        // invoices dated on the first day are all in; the one dated on the 1st is not in a period that starts on the 2nd
        $this->in($this->main, fn () => $this->assertSame(0, $m->invoiceTotals($this->filters('2026-11-02', '2026-11-30'))['n']));
    }

    // --- the numbers -----------------------------------------------------------------------------------------------

    /**
     * main:  inv1 Alpha 10,000 - 1,000 discount = 9,000   paid 4,000 UPI (11-10) + 1,000 cash (11-12)   balance 4,000   (partially paid)
     *        inv2 Alpha  2,000                              paid 2,000 cash (11-11)                       balance 0       (paid)
     *        inv3 Alpha    500  paid 200 cash (11-10) then cancelled                                      (excluded from billed, 200 stays collected)
     *        inv4 Beta   6,000  on an EMI plan: 1,000 down (cash 11-13) + 1,000 instalment (UPI 11-14)    balance 4,000
     *        inv5 Beta   1,500  unpaid                                                                    balance 1,500
     *        stand-alone EMI plan 3,000, no down payment, 500 paid cash 11-15                             balance 2,500
     * north: inv6 Alpha  3,000  paid 3,000 card (11-16)
     */
    private function seedClinic(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 10000, [[4000, 'upi', '2026-11-10'], [1000, 'cash', '2026-11-12']], 1000);
        $this->bill($this->main, $this->docA, '2026-11-11', 2000, [[2000, 'cash', '2026-11-11']]);
        $c = $this->bill($this->main, $this->docA, '2026-11-10', 500, [[200, 'cash', '2026-11-10']]);
        $this->in($this->main, fn () => app(InvoiceService::class)->cancel($c, 'Duplicate', $this->admin));

        $inv4 = $this->bill($this->main, $this->docB, '2026-11-13', 6000);
        $this->in($this->main, function () use ($inv4) {
            $plan = app(EmiService::class)->create([
                'patient_id' => $inv4->patient_id, 'invoice_id' => $inv4->id, 'treatment_name' => 'Aligners', 'total_amount' => 6000, 'down_payment' => 1000,
                'pay_mode' => 'cash', 'calc_by' => 'monthly', 'monthly_amount' => 1000, 'start_date' => '2026-08-01', 'due_day' => 15,
            ]);
            Payment::query()->where('emi_plan_id', $plan->id)->update(['payment_date' => '2026-11-13']);
            $p = app(EmiPaymentService::class)->collect($plan, ['amount' => 1000, 'mode' => 'upi', 'reference_no' => 'U1', 'payment_date' => '2026-11-14']);
            $this->assertSame('2026-11-14', $p->payment_date->toDateString());
        });
        $this->bill($this->main, $this->docB, '2026-11-14', 1500);

        $this->in($this->main, function () {
            $patient = Patient::factory()->create();
            $plan = app(EmiService::class)->create([
                'patient_id' => $patient->id, 'treatment_name' => 'Braces', 'total_amount' => 3000, 'down_payment' => 0,
                'calc_by' => 'monthly', 'monthly_amount' => 500, 'start_date' => '2026-08-01', 'due_day' => 20,
            ]);
            app(EmiPaymentService::class)->collect($plan, ['amount' => 500, 'mode' => 'cash', 'payment_date' => '2026-11-15']);
        });

        $this->bill($this->north, $this->docA, '2026-11-16', 3000, [[3000, 'card', '2026-11-16']]);
    }

    public function test_every_dashboard_figure_reconciles_with_raw_sums(): void
    {
        $this->seedClinic();
        $m = app(FinancialMetrics::class);
        $data = $this->in($this->main, fn () => app(FinancialAnalyticsService::class)->dashboard(AnalyticsPeriod::resolve('custom', '2026-11-01', '2026-11-30'), null));
        $raw = fn (string $sql) => (int) round(100 * (float) DB::selectOne($sql)->v);
        $rupees = fn (int $paise) => from_paise($paise);

        // main branch only (the dashboard is scoped to the branch the admin is working in)
        $mainId = $this->main->id;
        $collectedRaw = $raw("select coalesce(sum(amount),0) v from payments where branch_id = {$mainId} and payment_date between '2026-11-01' and '2026-11-30'");
        $this->assertSame($rupees($collectedRaw), $this->card($data, 'collected'), 'collected = raw sum of payments');
        $this->assertSame('9700.00', $this->card($data, 'collected'));   // invoices 4000+1000+2000+200, EMI 1000 down + 1000 + 500

        $billedRaw = $raw("select coalesce(sum(grand_total),0) v from invoices where branch_id = {$mainId} and status <> 'cancelled' and invoice_date between '2026-11-01' and '2026-11-30'");
        $this->assertSame($rupees($billedRaw), $this->card($data, 'billed'));
        $this->assertSame('18500.00', $this->card($data, 'billed'));   // 9000 + 2000 + 6000 + 1500

        $outstandingRaw = $raw("select coalesce(sum(balance_amount),0) v from invoices where branch_id = {$mainId} and status <> 'cancelled'")
            + $raw("select coalesce(sum(balance_amount),0) v from emi_plans where branch_id = {$mainId} and invoice_id is null and status in ('active','defaulted')");
        $this->assertSame($rupees($outstandingRaw), $this->card($data, 'outstanding'));
        $this->assertSame('12000.00', $this->card($data, 'outstanding'));   // 4000 + 0 + 4000 + 1500 + 2500

        $emiCollectedRaw = $raw("select coalesce(sum(amount),0) v from payments where branch_id = {$mainId} and type = 'emi' and payment_date between '2026-11-01' and '2026-11-30'");
        $this->assertSame($rupees($emiCollectedRaw), $this->card($data, 'emi_collected'));
        $this->assertSame('2500.00', $this->card($data, 'emi_collected'));   // 1000 down + 1000 instalment + 500

        $this->assertSame('1000.00', $this->card($data, 'discounts'));
        $this->assertSame($rupees($raw("select coalesce(sum(balance_amount),0) v from emi_plans where branch_id = {$mainId} and status in ('active','defaulted')")), $this->card($data, 'emi_outstanding'));
        $this->assertSame('6500.00', $this->card($data, 'emi_outstanding'));   // 4000 (linked) + 2500 (stand-alone)

        $overdueRaw = $raw("select coalesce(sum(i.amount - i.paid_amount),0) v from emi_installments i join emi_plans p on p.id = i.emi_plan_id where p.branch_id = {$mainId} and p.status in ('active','defaulted') and i.paid_amount < i.amount and i.due_date < '2026-11-17'");
        $this->assertSame($rupees($overdueRaw), $this->card($data, 'overdue'));
        $this->assertGreaterThan(0, $overdueRaw);

        // invoice statuses
        $this->assertSame(1, $this->card($data, 'unpaid_invoices'));
        $this->assertSame(2, $this->card($data, 'partial_invoices'));   // inv1 and inv4 (money taken, balance left)

        // chart series add up to the same totals
        $this->assertEqualsWithDelta(9700.0, array_sum($this->chart($data, 'daily_revenue')['datasets'][0]['data']), 0.001);
        $this->assertEqualsWithDelta(9700.0, array_sum($this->chart($data, 'payment_methods')['datasets'][0]['data']), 0.001);
        [$paid, $due] = $this->chart($data, 'outstanding_vs_collected')['datasets'][0]['data'];
        $this->assertEqualsWithDelta(18500.0, $paid + $due, 0.001, 'paid + balance = billed');

        // the payment table has the same total as the card
        $this->assertSame('9700.00', from_paise(array_sum(array_map(fn ($r) => to_paise($r['amount']), $data['methods']))));
        $this->assertEqualsWithDelta(100.0, array_sum(array_column($data['methods'], 'share')), 0.2);

        // the dashboard figure IS the report figure (one owner)
        $this->actingAs($this->admin)->get('/reports/daily-collection?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('₹9,700.00');
        $this->actingAs($this->admin)->get('/reports/payments?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('₹9,700.00');
    }

    public function test_collected_is_counted_once_and_invoice_paid_amount_reconciles_with_receipts(): void
    {
        $this->seedClinic();

        // every receipt tied to an invoice (invoice or EMI type) adds up to what the invoices say they received, cancelled ones included
        $linked = (int) round(100 * (float) DB::table('payments')->whereNotNull('invoice_id')->sum('amount'));
        $paidOnInvoices = (int) round(100 * (float) DB::table('invoices')->sum('paid_amount'));
        $this->assertSame($paidOnInvoices, $linked);

        // EMI receipts = what plans say they received (instalments + down payments)
        $emiReceipts = (int) round(100 * (float) DB::table('payments')->where('type', 'emi')->sum('amount'));
        $planSide = (int) round(100 * (float) (DB::table('emi_plans')->sum('paid_amount') + DB::table('emi_plans')->sum('down_payment')));
        $this->assertSame($planSide, $emiReceipts);

        // total collected (all branches, whole life) is invoice receipts + EMI receipts, never summing invoice.paid_amount again
        [$inv, $emi] = $this->rawReceipts();
        $current = app(CurrentBranch::class);
        $current->set(null, $this->main);
        try {
            $this->assertSame($inv + $emi, app(FinancialMetrics::class)->collected(new ReportFilters));
        } finally {
            $current->clear();
        }
    }

    public function test_cancelled_invoices_are_not_billed_but_money_already_received_stays_collected(): void
    {
        $c = $this->bill($this->main, $this->docA, '2026-11-10', 500, [[200, 'cash', '2026-11-10']]);
        $this->in($this->main, fn () => app(InvoiceService::class)->cancel($c, 'Duplicate', $this->admin));
        $this->bill($this->main, $this->docA, '2026-11-10', 1000);

        $data = $this->dashboard('custom', null, '2026-11-01', '2026-11-30');
        $this->assertSame('1000.00', $this->card($data, 'billed'));
        $this->assertSame('200.00', $this->card($data, 'collected'));
        $this->assertSame('1000.00', $this->card($data, 'outstanding'), 'a cancelled balance is not owed');
        $this->assertSame(1, $this->card($data, 'unpaid_invoices'));
    }

    public function test_emi_payments_are_counted_once_and_invoice_linked_plans_do_not_double_outstanding(): void
    {
        $this->seedClinic();
        $m = app(FinancialMetrics::class);

        $this->in($this->main, function () use ($m) {
            $f = $this->filters('2026-11-01', '2026-11-30');
            $this->assertSame(250000, $m->emiCollected($f));
            $this->assertSame(720000, $m->collectedByType($f)['invoice']['paise']);
            $this->assertSame(250000, $m->collectedByType($f)['emi']['paise']);
            $this->assertSame(1200000, $m->outstanding()['total']);
            $this->assertSame(250000, $m->outstanding()['emi'], 'only the stand-alone plan is added on top of invoice balances');
            $this->assertSame(650000, $m->emiOutstanding());
            $this->assertSame($m->collected($f), $m->collectedByType($f)['invoice']['paise'] + $m->collectedByType($f)['emi']['paise']);
        });
    }

    public function test_overdue_covers_emi_instalments_only_and_ignores_future_and_paid_ones(): void
    {
        $this->seedClinic();
        $m = app(FinancialMetrics::class);
        $overdue = $this->in($this->main, fn () => $m->overdueEmi());
        $count = $this->in($this->main, fn () => EmiInstallment::query()->overdue()->count());

        $this->assertSame($count, $overdue['n']);
        $this->assertGreaterThan(0, $overdue['n']);
        $this->in($this->main, fn () => $this->assertSame($overdue['paise'], $m->overdueEmi()['paise']));
        // with the doctor filter only the plan tied to Beta's invoice is looked at
        $beta = $this->in($this->main, fn () => $m->overdueEmi($this->docB->id));
        $alpha = $this->in($this->main, fn () => $m->overdueEmi($this->docA->id));
        $this->assertLessThan($overdue['paise'], $beta['paise']);
        $this->assertSame(0, $alpha['paise']);
    }

    public function test_doctor_filter_limits_everything_to_that_doctors_invoices_and_their_payments(): void
    {
        $this->seedClinic();

        $alpha = $this->dashboard('custom', $this->docA->id, '2026-11-01', '2026-11-30');
        $this->assertSame('11000.00', $this->card($alpha, 'billed'), 'Alpha, main branch: 9,000 + 2,000 (cancelled left out)');
        $this->assertSame('7200.00', $this->card($alpha, 'collected'), '4,000 + 1,000 + 2,000 + 200 on the cancelled bill');

        $beta = $this->dashboard('custom', $this->docB->id, '2026-11-01', '2026-11-30');
        $this->assertSame('7500.00', $this->card($beta, 'billed'));
        $this->assertSame('2000.00', $this->card($beta, 'collected'), "the plan's down payment and instalment; the stand-alone plan has no doctor");
        $this->assertSame('5500.00', $this->card($beta, 'outstanding'), 'invoice balances only: 4,000 + 1,500');

        $stranger = Doctor::factory()->create(['name' => 'Dr. Idle']);
        $none = $this->dashboard('custom', $stranger->id, '2026-11-01', '2026-11-30');
        $this->assertSame('0.00', $this->card($none, 'billed'));
        $this->assertSame('0.00', $this->card($none, 'collected'));
    }

    public function test_collection_windows_today_yesterday_week_month_year(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-17', 5000, [[300, 'cash', '2026-11-17']]);
        $this->bill($this->main, $this->docA, '2026-11-16', 5000, [[200, 'cash', '2026-11-16']]);
        $this->bill($this->main, $this->docA, '2026-11-12', 5000, [[100, 'cash', '2026-11-12']]);   // Thursday of the week of Mon 16th? No: previous week
        $this->bill($this->main, $this->docA, '2026-11-02', 5000, [[400, 'cash', '2026-11-02']]);
        $this->bill($this->main, $this->docA, '2026-02-01', 5000, [[800, 'upi', '2026-02-01']]);
        $this->bill($this->main, $this->docA, '2025-12-31', 5000, [[1600, 'cash', '2025-12-31']]);

        $d = $this->dashboard('last_7_days');
        $this->assertSame('300.00', $this->card($d, 'collected_today'));
        $this->assertSame('200.00', $this->card($d, 'collected_yesterday'));
        $this->assertSame('500.00', $this->card($d, 'collected_week'), 'week starts Monday 16th');
        $this->assertSame('1000.00', $this->card($d, 'collected_month'));
        $this->assertSame('1800.00', $this->card($d, 'collected_year'));
        // 7-day period: 11th..17th = 300 + 200 + 100
        $this->assertSame('600.00', $this->card($d, 'collected'));
    }

    // --- charts ----------------------------------------------------------------------------------------------------

    public function test_daily_chart_has_one_point_per_day_including_empty_days(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 2000, [[700, 'cash', '2026-11-10']]);
        $d = $this->dashboard('custom', null, '2026-11-08', '2026-11-12');
        $chart = $this->chart($d, 'daily_revenue');

        $this->assertSame(['08-11', '09-11', '10-11', '11-11', '12-11'], $chart['labels']);
        $this->assertSame([0, 0, 700, 0, 0], array_map('intval', $chart['datasets'][0]['data']));
    }

    public function test_monthly_and_yearly_charts_bucket_by_calendar_month_and_year(): void
    {
        $this->bill($this->main, $this->docA, '2026-10-31', 5000, [[100, 'cash', '2026-10-31']]);
        $this->bill($this->main, $this->docA, '2026-11-01', 5000, [[200, 'cash', '2026-11-01']]);
        $this->bill($this->main, $this->docA, '2025-12-31', 5000, [[400, 'cash', '2025-12-31']]);
        $this->bill($this->main, $this->docA, '2024-06-01', 5000, [[800, 'cash', '2024-06-01']]);

        $d = $this->dashboard();
        $monthly = $this->chart($d, 'monthly_revenue');
        $this->assertCount(12, $monthly['labels']);
        $this->assertSame('Dec 25', $monthly['labels'][0]);
        $this->assertSame('Nov 26', $monthly['labels'][11]);
        $this->assertEqualsWithDelta(400.0, $monthly['datasets'][0]['data'][0], 0.001);
        $this->assertEqualsWithDelta(100.0, $monthly['datasets'][0]['data'][10], 0.001);
        $this->assertEqualsWithDelta(200.0, $monthly['datasets'][0]['data'][11], 0.001);

        $yearly = $this->chart($d, 'yearly_revenue');
        $this->assertSame(['2022', '2023', '2024', '2025', '2026'], $yearly['labels']);
        $this->assertEquals([0, 0, 800, 400, 300], $yearly['datasets'][0]['data']);
    }

    public function test_payment_method_breakdown(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'cash', '2026-11-10'], [500, 'upi', '2026-11-10'], [500, 'upi', '2026-11-11']]);
        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'card', '2026-11-10']]);
        $d = $this->dashboard('custom', null, '2026-11-01', '2026-11-30');

        $methods = collect($d['methods'])->keyBy('mode');
        $this->assertSame('1000.00', $methods['cash']['amount']);
        $this->assertSame('1000.00', $methods['upi']['amount']);
        $this->assertSame(2, $methods['upi']['n']);
        $this->assertSame(33.3, $methods['card']['share']);
        $this->assertEqualsWithDelta(3000.0, array_sum($this->chart($d, 'payment_methods')['datasets'][0]['data']), 0.001);
    }

    public function test_branch_performance_compares_branches_when_all_branches_is_chosen(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'cash', '2026-11-10']]);
        $this->bill($this->north, $this->docA, '2026-11-10', 3000, [[3000, 'cash', '2026-11-10']]);

        $current = app(CurrentBranch::class);
        $current->set(null, $this->main);
        try {
            $data = app(FinancialAnalyticsService::class)->dashboard(AnalyticsPeriod::resolve('custom', '2026-11-01', '2026-11-30'));
        } finally {
            $current->clear();
        }
        $chart = $this->chart($data, 'branch_performance');
        $this->assertSame(['Main Branch', 'North Branch'], $chart['labels']);
        $this->assertEquals([5000, 3000], $chart['datasets'][0]['data']);
        $this->assertEquals([1000, 3000], $chart['datasets'][1]['data']);

        // one branch chosen: only that branch
        $one = $this->dashboard('custom', null, '2026-11-01', '2026-11-30');
        $this->assertSame(['Main Branch'], $this->chart($one, 'branch_performance')['labels']);
        $this->assertSame('1000.00', $this->card($one, 'collected'));
    }

    public function test_doctor_performance_chart_uses_the_invoice_basis_of_the_doctor_report(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'cash', '2026-11-10']]);
        $this->bill($this->main, $this->docB, '2026-11-11', 2000, [[2000, 'cash', '2026-11-11']]);
        $this->bill($this->main, null, '2026-11-11', 700);

        $chart = $this->chart($this->dashboard('custom', null, '2026-11-01', '2026-11-30'), 'doctor_performance');
        $this->assertSame(['Dr. Alpha', 'Dr. Beta', 'No doctor'], $chart['labels']);
        $this->assertEquals([5000, 2000, 700], $chart['datasets'][0]['data']);
        $this->assertEquals([1000, 2000, 0], $chart['datasets'][1]['data']);

        // same numbers as the Doctor-wise Revenue report
        $this->actingAs($this->admin)->get('/reports/doctor-revenue?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('₹7,700.00')->assertSee('₹3,000.00');
    }

    public function test_new_vs_returning_patients_and_appointment_statistics(): void
    {
        $this->in($this->main, function () {
            $old = Patient::factory()->create();
            $new = Patient::factory()->create();
            Visit::factory()->create(['patient_id' => $old->id, 'doctor_id' => $this->docA->id, 'visit_date' => '2026-09-01']);
            Visit::factory()->create(['patient_id' => $old->id, 'doctor_id' => $this->docA->id, 'visit_date' => '2026-11-05']);
            Visit::factory()->create(['patient_id' => $old->id, 'doctor_id' => $this->docA->id, 'visit_date' => '2026-11-06']);
            Visit::factory()->create(['patient_id' => $new->id, 'doctor_id' => $this->docA->id, 'visit_date' => '2026-11-07']);
            foreach (['confirmed', 'confirmed', 'completed', 'cancelled'] as $i => $status) {
                $appointment = new Appointment([
                    'patient_id' => $old->id, 'doctor_id' => $this->docA->id, 'appointment_date' => '2026-11-0'.($i + 3),
                    'appointment_time' => '10:00', 'duration_minutes' => 30, 'status' => $status, 'appointment_type' => 'consultation',
                ]);
                $appointment->booking_number = 'BK-'.$i;
                $appointment->save();
            }
        });

        $d = $this->dashboard('custom', null, '2026-11-01', '2026-11-30');
        $this->assertSame([1, 1], $this->chart($d, 'new_vs_returning')['datasets'][0]['data'], 'a patient with two visits in the period is counted once');
        $stats = array_combine($this->chart($d, 'appointment_stats')['labels'], $this->chart($d, 'appointment_stats')['datasets'][0]['data']);
        $this->assertSame(2, $stats['Confirmed']);
        $this->assertSame(1, $stats['Completed']);
        $this->assertSame(1, $stats['Cancelled']);
        $this->assertSame(0, $stats['No-show']);
    }

    public function test_an_empty_clinic_shows_zeros_and_empty_states_not_invented_numbers(): void
    {
        $this->actingAs($this->admin)->get('/analytics/financial')->assertOk()
            ->assertSee('Financial analytics')->assertSee('No payments received in this period.')->assertSee('Nothing to chart for these filters.')
            ->assertSee('Refunds are not tracked');
        $d = $this->dashboard();
        foreach (['billed', 'collected', 'outstanding', 'overdue', 'emi_collected', 'discounts'] as $k) {
            $this->assertSame('0.00', $this->card($d, $k));
        }
    }

    // --- screens, filters, permissions ---------------------------------------------------------------------------------

    public function test_the_page_and_the_json_feed_render_for_the_admin_with_every_filter(): void
    {
        $this->seedClinic();
        $page = $this->actingAs($this->admin)->get('/analytics/financial?preset=custom&from=2026-11-01&to=2026-11-30&doctor_id='.$this->docA->id)->assertOk();
        $page->assertSee('Daily revenue')->assertSee('Branch performance')->assertSee('Doctor performance')->assertSee('New vs returning patients')->assertSee('Payment methods')
            ->assertSee('data-analytics-chart="daily_revenue"', false)->assertSee('id="analytics-data"', false);

        foreach (array_keys(AnalyticsPeriod::PRESETS) as $preset) {
            if ($preset !== 'custom') {
                $this->actingAs($this->admin)->get('/analytics/financial?preset='.$preset)->assertOk();
            }
        }
        $json = $this->actingAs($this->admin)->getJson('/analytics/financial/data?preset=custom&from=2026-11-01&to=2026-11-30')->assertOk()->json();
        $this->assertSame('9700.00', collect($json['cards'])->firstWhere('key', 'collected')['value']);
        $this->assertSame('2026-11-01', $json['period']['from']);
    }

    public function test_validation_of_the_filters(): void
    {
        $this->actingAs($this->admin)->get('/analytics/financial?preset=custom')->assertSessionHasErrors(['from', 'to']);
        $this->actingAs($this->admin)->get('/analytics/financial?preset=custom&from=2026-11-10&to=2026-11-01')->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->get('/analytics/financial?preset=custom&from=2024-01-01&to=2026-01-01')->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->get('/analytics/financial?preset=custom&from=2026-01-01&to=2026-12-31')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/analytics/financial?preset=bogus')->assertSessionHasErrors('preset');
        $this->actingAs($this->admin)->get('/analytics/financial?doctor_id=abc')->assertSessionHasErrors('doctor_id');
        $this->actingAs($this->admin)->getJson('/analytics/financial/data?preset=custom')->assertStatus(422);
    }

    public function test_only_users_with_reports_view_can_open_the_dashboard(): void
    {
        $rita = User::factory()->create()->assignRole('receptionist');
        $doc = User::factory()->create()->assignRole('doctor');

        $this->get('/analytics/financial')->assertRedirect('/login');
        foreach ([$rita, $doc] as $user) {
            $this->actingAs($user)->get('/analytics/financial')->assertForbidden();
            $this->actingAs($user)->getJson('/analytics/financial/data')->assertForbidden();
            $this->actingAs($user)->get('/reports/payments')->assertForbidden();
            $this->actingAs($user)->get('/reports/branch-revenue')->assertForbidden();
            $this->actingAs($user)->get('/reports/payment-methods')->assertForbidden();
        }
        $this->actingAs($this->admin)->get('/analytics/financial')->assertOk()->assertSee('Financial analytics');
        $this->actingAs($this->admin)->get('/reports')->assertOk()->assertSee('Payments')->assertSee('Branch-wise Revenue')->assertSee('Payment Methods');
    }

    public function test_menu_item_is_shown_to_admins_only(): void
    {
        $rita = User::factory()->create()->assignRole('receptionist');

        $this->actingAs($this->admin)->get('/dashboard')->assertSee(route('analytics.financial'), false);
        $this->actingAs($rita)->get('/dashboard')->assertDontSee(route('analytics.financial'), false);
    }

    // --- branch and tenant isolation -------------------------------------------------------------------------------------

    public function test_branch_switch_changes_the_dashboard_and_other_branches_are_not_mixed_in(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'cash', '2026-11-10']]);
        $this->bill($this->north, $this->docA, '2026-11-10', 3000, [[3000, 'cash', '2026-11-10']]);
        $q = 'preset=custom&from=2026-11-01&to=2026-11-30';

        $json = fn (string $extra) => $this->actingAs($this->admin)->getJson('/analytics/financial/data?'.$q.$extra)->assertOk()->json();
        $collected = fn (array $j) => collect($j['cards'])->firstWhere('key', 'collected')['value'];

        $this->assertSame('1000.00', $collected($json('')), 'default: the admin works in the main branch');
        $this->assertSame('3000.00', $collected($json('&branch='.$this->north->id)));
        $this->assertSame('4000.00', $collected($json('&branch=all')));
        $this->actingAs($this->admin)->get('/analytics/financial?'.$q.'&branch=all')->assertOk()->assertSee('All branches')->assertSee('North Branch');
    }

    public function test_another_clinics_money_never_reaches_this_dashboard_or_its_reports(): void
    {
        $orgB = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'BMAIN', 'is_active' => true]);
        $branchB->organization_id = $orgB->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $orgB->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $docB = $this->in($branchB, fn () => Doctor::factory()->create(['name' => 'Dr. Beta Clinic', 'consultation_fee' => 0]));

        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'cash', '2026-11-10']]);
        $this->bill($branchB, $docB, '2026-11-10', 9000, [[9000, 'cash', '2026-11-10']]);
        $q = '?preset=custom&from=2026-11-01&to=2026-11-30';

        $a = $this->actingAs($this->admin)->getJson('/analytics/financial/data'.$q)->assertOk()->json();
        $this->assertSame('1000.00', collect($a['cards'])->firstWhere('key', 'collected')['value']);
        $this->assertSame('5000.00', collect($a['cards'])->firstWhere('key', 'billed')['value']);
        $this->assertSame('4000.00', collect($a['cards'])->firstWhere('key', 'outstanding')['value']);
        $this->assertStringNotContainsString('Beta Main', json_encode($a));
        $this->assertStringNotContainsString('Beta Clinic', json_encode($a));

        $b = $this->actingAs($adminB)->getJson('/analytics/financial/data'.$q)->assertOk()->json();
        $this->assertSame('9000.00', collect($b['cards'])->firstWhere('key', 'collected')['value']);
        $this->assertSame('0.00', collect($b['cards'])->firstWhere('key', 'outstanding')['value']);

        // forged ids
        $this->actingAs($this->admin)->get('/analytics/financial'.$q.'&doctor_id='.$docB->id)->assertSessionHasErrors('doctor_id');
        $this->actingAs($this->admin)->get('/analytics/financial'.$q.'&branch='.$branchB->id)->assertForbidden();
        $this->actingAs($this->admin)->get('/reports/payments'.$q.'&branch='.$branchB->id)->assertForbidden();
        $this->actingAs($this->admin)->get('/reports/payments'.$q)->assertOk()->assertSee('₹1,000.00')->assertDontSee('9,000');
        $this->actingAs($this->admin)->get('/reports/branch-revenue'.$q.'&branch=all')->assertOk()->assertDontSee('Beta Main');
    }

    // --- reports ------------------------------------------------------------------------------------------------------

    public function test_new_reports_are_registered_and_numbers_match_the_dashboard(): void
    {
        $this->seedClinic();
        $keys = array_keys(ReportRegistry::all());
        foreach (['payments', 'branch-revenue', 'payment-methods', 'daily-collection', 'outstanding-dues', 'invoices', 'emi', 'doctor-revenue'] as $k) {
            $this->assertContains($k, $keys);
        }

        $run = fn (string $key, array $in) => $this->in($this->main, fn () => ($d = ReportRegistry::find($key))->run(ReportFilters::for($d, $in)));
        $fig = fn ($r, string $label) => collect($r->summary)->firstWhere('label', $label)['value'];
        $range = ['from' => '2026-11-01', 'to' => '2026-11-30'];

        $pay = $run('payments', $range);
        $this->assertSame('9700.00', $fig($pay, 'Total collected'));
        $this->assertSame('7200.00', $fig($pay, 'Invoice payments'));
        $this->assertSame('2500.00', $fig($pay, 'EMI payments'));
        $this->assertSame(970000, collect($pay->sections[1]->rows)->sum(fn ($r) => to_paise($r['amount'])), 'the receipt lines add up to the total');
        $this->assertSame('1000.00', $fig($run('payments', $range + ['mode' => 'cash', 'doctor_id' => $this->docB->id]), 'Total collected'), "Beta's cash: the down payment");
        $this->assertSame('5000.00', $fig($run('payments', $range + ['mode' => 'upi']), 'Total collected'));
    }

    public function test_payment_method_report_rows_add_up(): void
    {
        $this->seedClinic();
        $r = $this->in($this->main, fn () => ($d = ReportRegistry::find('payment-methods'))->run(ReportFilters::for($d, ['from' => '2026-11-01', 'to' => '2026-11-30'])));
        $rows = collect($r->sections[0]->rows)->keyBy('mode');

        $this->assertSame('4700.00', $rows['Cash']['total']);
        $this->assertSame('5000.00', $rows['UPI']['total']);
        $this->assertSame('1500.00', $rows['Cash']['emi']);
        $this->assertSame('1000.00', $rows['UPI']['emi']);
        $this->assertSame($r->sections[0]->totals['total'], from_paise($rows->sum(fn ($x) => to_paise($x['total']))));
    }

    public function test_branch_revenue_report_splits_by_branch_and_totals_match(): void
    {
        $this->seedClinic();
        $current = app(CurrentBranch::class);
        $current->set(null, $this->main);
        try {
            $d = ReportRegistry::find('branch-revenue');
            $r = $d->run(ReportFilters::for($d, ['from' => '2026-11-01', 'to' => '2026-11-30']));
        } finally {
            $current->clear();
        }
        $rows = collect($r->sections[0]->rows)->keyBy('branch');

        $this->assertSame('18500.00', $rows['Main Branch']['billed']);
        $this->assertSame('9700.00', $rows['Main Branch']['collected']);
        $this->assertSame('3000.00', $rows['North Branch']['billed']);
        $this->assertSame('3000.00', $rows['North Branch']['collected']);
        $this->assertSame('21500.00', $r->sections[0]->totals['billed']);
        $this->assertSame('12700.00', $r->sections[0]->totals['collected']);
    }

    public function test_the_new_reports_render_and_export(): void
    {
        $this->seedClinic();
        foreach (['payments', 'branch-revenue', 'payment-methods'] as $key) {
            $this->actingAs($this->admin)->get("/reports/{$key}?from=2026-11-01&to=2026-11-30")->assertOk();
            $this->actingAs($this->admin)->get("/reports/{$key}/excel?from=2026-11-01&to=2026-11-30")->assertOk();
            $this->actingAs($this->admin)->get("/reports/{$key}/pdf?from=2026-11-01&to=2026-11-30")->assertOk();
        }
    }

    // --- existing behaviour is unchanged -------------------------------------------------------------------------------------

    public function test_the_main_dashboard_cards_still_show_the_same_collection_and_outstanding(): void
    {
        $this->seedClinic();
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00', 'Asia/Kolkata'));
        $summary = $this->in($this->main, fn () => app(DashboardService::class)->summary());

        $this->assertEqualsWithDelta(9700.0, $summary['cards']['month_collection'], 0.001);
        $this->assertEqualsWithDelta(0.0, $summary['cards']['today_collection'], 0.001);
        $this->assertEqualsWithDelta(12000.0, $summary['cards']['total_outstanding'], 0.001);
        $this->actingAs($this->admin)->get('/dashboard')->assertOk();
    }

    // --- the extension seam --------------------------------------------------------------------------------------------------

    public function test_a_contributor_registered_in_the_registry_adds_a_section_without_touching_the_dashboard(): void
    {
        $this->bill($this->main, $this->docA, '2026-11-10', 5000, [[1000, 'cash', '2026-11-10']]);
        AnalyticsRegistry::register(FakeProfitContributor::class);

        $page = $this->actingAs($this->admin)->get('/analytics/financial?preset=custom&from=2026-11-01&to=2026-11-30')->assertOk();
        $page->assertSee('Fake profit section')->assertSee('Net of 250 spend')->assertSee('₹750.00')->assertSee('data-analytics-chart="fake_profit"', false);

        $json = $this->actingAs($this->admin)->getJson('/analytics/financial/data?preset=custom&from=2026-11-01&to=2026-11-30')->json();
        $this->assertSame('fake', $json['sections'][0]['key']);
        $this->assertSame('750.00', $json['sections'][0]['cards'][0]['value']);
        $this->assertEquals([10.0, 20.5], $json['sections'][0]['charts'][0]['datasets'][0]['data']);
    }

    public function test_a_contributor_with_a_permission_is_hidden_from_people_without_it(): void
    {
        AnalyticsRegistry::register(FakeProfitContributor::class);
        FakeProfitContributor::$permission = 'not.a.real.permission';

        try {
            $this->actingAs($this->admin)->get('/analytics/financial')->assertOk()->assertDontSee('Fake profit section');
        } finally {
            FakeProfitContributor::$permission = null;
        }
    }

    public function test_config_files_are_picked_up_and_bad_classes_are_refused(): void
    {
        AnalyticsRegistry::register(\stdClass::class);
        $this->expectException(\LogicException::class);
        AnalyticsRegistry::contributors();
    }

    // --- performance ---------------------------------------------------------------------------------------------------------

    public function test_a_large_data_set_does_not_change_the_number_of_queries_and_stays_correct(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get('/analytics/financial?preset=this_year')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->bill($this->main, $this->docA, '2026-11-10', 1000, [[500, 'cash', '2026-11-10']]);
        $this->actingAs($this->admin)->get('/analytics/financial')->assertOk();   // warm the permission cache so it is not counted
        $small = $queries();

        // hundreds of invoices, payments, visits across doctors, months, branches and modes (inserted directly: speed)
        $patient = $this->patient($this->main);
        $northPatient = $this->patient($this->north);
        $modes = ['cash', 'upi', 'card', 'bank_transfer', 'cheque'];
        $expect = 50000;   // the first invoice's 500 rupees in paise
        $this->in($this->main, function () use ($patient, $northPatient, $modes, &$expect) {
            for ($i = 0; $i < 300; $i++) {
                $branch = $i % 3 === 0 ? $this->north : $this->main;
                $date = Carbon::parse('2026-01-01')->addDays($i)->toDateString();
                $paid = 100 + ($i % 7) * 10;
                $invoice = new Invoice([
                    'invoice_number' => 'BULK-'.$i, 'patient_id' => ($branch->is($this->north) ? $northPatient : $patient)->id, 'doctor_id' => ($i % 2 ? $this->docA : $this->docB)->id,
                    'invoice_date' => $date, 'subtotal' => 1000, 'discount_amount' => 0, 'tax_amount' => 0, 'grand_total' => 1000, 'paid_amount' => $paid, 'balance_amount' => 1000 - $paid,
                    'status' => InvoiceStatus::PartiallyPaid,
                ]);
                $invoice->branch_id = $branch->id;
                $invoice->organization_id = $branch->organization_id;
                $invoice->save();
                $payment = new Payment([
                    'receipt_number' => 'BULK-R'.$i, 'patient_id' => $invoice->patient_id, 'type' => PaymentType::Invoice, 'invoice_id' => $invoice->id,
                    'amount' => $paid, 'mode' => $modes[$i % 5], 'payment_date' => $date, 'balance_after' => 1000 - $paid,
                ]);
                $payment->branch_id = $branch->id;
                $payment->organization_id = $branch->organization_id;
                $payment->save();
                if ($branch->is($this->main)) {
                    $expect += $paid * 100;
                }
            }
        });
        $large = $queries();

        $this->assertSame($small, $large, 'the number of queries does not grow with the data');
        $this->assertLessThan(75, $large);

        $data = $this->dashboard('this_year');
        $this->assertSame(from_paise($expect), $this->card($data, 'collected'), 'main branch: raw sum of the generated payments');
        $this->assertSame((int) DB::table('payments')->where('branch_id', $this->main->id)->count(), $this->in($this->main, fn () => app(FinancialMetrics::class)->receiptCount($this->filters('2026-01-01', '2026-12-31'))));
    }

    public function test_cards_and_charts_expose_money_as_exact_rupee_strings_and_floats_only_for_drawing(): void
    {
        $card = AnalyticsCard::money('x', 'X', 123456);
        $this->assertSame('1234.56', $card->toArray()['value']);

        $chart = new AnalyticsChart('c', 'C', 'bar', ['a'], [['label' => 'v', 'data' => [123456]]]);
        $this->assertSame([1234.56], $chart->toArray()['datasets'][0]['data']);
        $this->assertFalse($chart->isEmpty());
        $this->assertTrue((new AnalyticsChart('c', 'C', 'bar', ['a'], [['label' => 'v', 'data' => [0]]]))->isEmpty());
    }
}

/** A stand-in for the future expenses / P&L module: the seam it will use. */
class FakeProfitContributor implements AnalyticsContributor
{
    public static ?string $permission = null;

    public function key(): string
    {
        return 'fake';
    }

    public function title(): string
    {
        return 'Fake profit section';
    }

    public function permission(): ?string
    {
        return self::$permission;
    }

    public function cards(ReportFilters $filters): array
    {
        // built on the dashboard's own collected total, never a second calculation of it
        $collected = app(FinancialMetrics::class)->collected($filters);

        return [AnalyticsCard::money('net', 'Net after spend', $collected - 25000, 'success', 'bi-piggy-bank', 'Net of 250 spend')];
    }

    public function charts(ReportFilters $filters): array
    {
        return [new AnalyticsChart('fake_profit', 'Fake profit', 'bar', ['a', 'b'], [['label' => 'Profit', 'data' => [1000, 2050]]])];
    }
}
