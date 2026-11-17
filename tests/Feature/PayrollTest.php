<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PayrollComponentKind;
use App\Enums\PayrollStatus;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\PayrollEntry;
use App\Models\PayrollEntryLine;
use App\Models\PayrollRun;
use App\Models\PayrollStructure;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Services\PayrollCalculator;
use App\Services\PayrollService;
use App\Services\PayrollStructureService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/**
 * Payroll: structures, attendance-based calculation, the draft -> reviewed -> approved -> paid workflow, immutability,
 * reversal, payslip access, reports, and tenant / branch isolation. "Now" is fixed to 15 Dec 2026, so November 2026
 * (30 days) is the last full month and 30 000 basic is exactly 1 000 a day.
 */
class PayrollTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private const MONTH = '2026-11';

    private User $admin;

    private Employee $asha;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        $this->asha = Employee::factory()->create(['name' => 'Asha Nair', 'employee_code' => 'EMP-001']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // --- helpers -------------------------------------------------------------------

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

    private function as(string $role): static
    {
        return $this->actingAs(User::factory()->create()->assignRole($role));
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function structure(Employee $e, string $basic = '30000.00', array $lines = [], string $from = '2026-01-01'): PayrollStructure
    {
        return $this->in(Branch::query()->findOrFail($e->branch_id), fn () => app(PayrollStructureService::class)->save($e, ['effective_from' => $from, 'basic_salary' => $basic, 'lines' => $lines]));
    }

    private function mark(Employee $e, string $date, AttendanceStatus $status): void
    {
        $this->in(Branch::query()->findOrFail($e->branch_id), fn () => Attendance::create(['employee_id' => $e->id, 'attendance_date' => $date, 'status' => $status->value]));
    }

    private function generate(?User $by = null, string $month = self::MONTH)
    {
        return $this->actingAs($by ?? $this->admin)->post('/payroll/runs', ['month' => $month]);
    }

    private function entryOf(Employee $e, string $month = '2026-11'): PayrollEntry
    {
        return PayrollEntry::query()->where('employee_id', $e->id)->whereDate('period_month', $month.'-01')->latest('id')->firstOrFail();
    }

    private function approved(?Employee $e = null): PayrollEntry
    {
        $e ??= $this->asha;
        $this->structure($e);
        $this->generate();
        $run = PayrollRun::query()->latest('id')->firstOrFail();
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review");
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve");

        return $this->entryOf($e);
    }

    /** A non-admin with every payroll right who works in exactly one branch (admins can reach every branch of their clinic). */
    private function payrollUser(Branch $branch): User
    {
        $user = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.manage', 'payroll.approve', 'payroll.pay');
        $user->branches()->sync([$branch->id]);

        return $user;
    }

    private function payData(array $over = []): array
    {
        return $over + ['payment_date' => '2026-12-10', 'mode' => 'cash'];
    }

    // --- calculation -----------------------------------------------------------------

    private function calc(Employee $e, PayrollStructure $s): array
    {
        return app(PayrollCalculator::class)->calculate($e, Carbon::parse('2026-11-01'), $s->load('lines'));
    }

    public function test_full_month_without_attendance_records_pays_the_whole_basic(): void
    {
        $c = $this->calc($this->asha, $this->structure($this->asha));

        $this->assertSame(30, $c['period_days']);
        $this->assertSame('30.0', $c['payable_days']);
        $this->assertSame('30000.00', $c['earned_basic']);
        $this->assertSame('30000.00', $c['net_pay']);
        $this->assertSame(30, $c['unmarked_days']);
    }

    public function test_absent_half_day_and_leave_proration(): void
    {
        foreach (['01', '02', '03'] as $d) {
            $this->mark($this->asha, "2026-11-$d", AttendanceStatus::Absent);
        }
        foreach (['04', '05'] as $d) {
            $this->mark($this->asha, "2026-11-$d", AttendanceStatus::HalfDay);
        }
        $this->mark($this->asha, '2026-11-06', AttendanceStatus::Leave);
        $this->mark($this->asha, '2026-11-07', AttendanceStatus::Present);

        $c = $this->calc($this->asha, $this->structure($this->asha));

        // 30 days - 3 absent - 2 half days (1 day) = 26; leave is paid; unmarked days are paid
        $this->assertSame('26.0', $c['payable_days']);
        $this->assertSame('26000.00', $c['earned_basic']);
        $this->assertSame([3, 2, 1, 1, 23], [$c['absent_days'], $c['half_days'], $c['leave_days'], $c['present_days'], $c['unmarked_days']]);
    }

    public function test_unmarked_days_and_leave_can_be_configured_as_unpaid(): void
    {
        foreach (range(1, 10) as $d) {
            $this->mark($this->asha, sprintf('2026-11-%02d', $d), AttendanceStatus::Present);
        }
        $this->mark($this->asha, '2026-11-11', AttendanceStatus::Leave);
        config(['payroll.unmarked_days_paid' => false, 'payroll.leave_is_paid' => false]);

        $c = $this->calc($this->asha, $this->structure($this->asha));

        $this->assertSame('10.0', $c['payable_days']);   // 10 present; leave and 19 unmarked days unpaid
        $this->assertSame('10000.00', $c['earned_basic']);
    }

    public function test_a_mid_month_joiner_is_paid_only_from_the_joining_date(): void
    {
        $joiner = Employee::factory()->create(['joining_date' => '2026-11-16']);
        $this->mark($joiner, '2026-11-20', AttendanceStatus::Absent);
        $this->mark($joiner, '2026-11-02', AttendanceStatus::Absent);   // before joining: ignored

        $c = $this->calc($joiner, $this->structure($joiner));

        $this->assertSame(15, $c['payable_window_days']);
        $this->assertSame('14.0', $c['payable_days']);
        $this->assertSame('14000.00', $c['earned_basic']);
        $this->assertSame(1, $c['absent_days']);
    }

    public function test_components_fixed_percentage_prorated_and_not_and_deductions(): void
    {
        foreach (['01', '02', '03', '04'] as $d) {
            $this->mark($this->asha, "2026-11-$d", AttendanceStatus::Absent);
        }
        $s = $this->structure($this->asha, '30000.00', [
            ['name' => 'HRA', 'kind' => 'earning', 'calc_type' => 'percent_of_basic', 'value' => '12.50'],
            ['name' => 'Travel', 'kind' => 'earning', 'calc_type' => 'fixed', 'value' => '1500.00', 'prorate' => 1],
            ['name' => 'Uniform', 'kind' => 'earning', 'calc_type' => 'fixed', 'value' => '300.00'],        // not prorated
            ['name' => 'Canteen', 'kind' => 'deduction', 'calc_type' => 'fixed', 'value' => '200.00'],
            ['name' => 'Advance', 'kind' => 'deduction', 'calc_type' => 'percent_of_basic', 'value' => '10'],
        ]);

        $c = $this->calc($this->asha, $s);

        // earned basic 26000; HRA 12.5% = 3250; Travel 1500*26/30 = 1300; Uniform 300 => gross 30850; deductions 200 + 2600
        $this->assertSame('26000.00', $c['earned_basic']);
        $this->assertSame(['3250.00', '1300.00', '300.00', '200.00', '2600.00'], array_column($c['lines'], 'amount'));
        $this->assertSame('30850.00', $c['total_earnings']);
        $this->assertSame('2800.00', $c['total_deductions']);
        $this->assertSame('28050.00', $c['net_pay']);
    }

    public function test_money_is_rounded_in_paise_not_floats(): void
    {
        $this->mark($this->asha, '2026-11-01', AttendanceStatus::Absent);
        $c = $this->calc($this->asha, $this->structure($this->asha, '10000.00'));

        $this->assertSame('9666.67', $c['earned_basic']);   // 10000 x 29 / 30
    }

    // --- salary structures -----------------------------------------------------------------

    public function test_admin_saves_a_salary_structure_and_it_is_audited(): void
    {
        $this->actingAs($this->admin)->put("/payroll/structures/{$this->asha->id}", [
            'effective_from' => '2026-01-01', 'basic_salary' => '25000', 'notes' => 'Joining pay',
            'lines' => [
                ['name' => 'HRA', 'kind' => 'earning', 'calc_type' => 'percent_of_basic', 'value' => '10'],
                ['name' => '', 'kind' => 'earning', 'calc_type' => 'fixed', 'value' => ''],   // blank row is ignored
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $s = PayrollStructure::firstOrFail();
        $this->assertSame('25000.00', $s->basic_salary);
        $this->assertCount(1, $s->lines);
        $this->assertNotNull($s->created_by);
        $this->assertTrue(ActivityLog::where('subject_type', 'payroll_structure')->where('event', 'components changed')->exists());
        $this->actingAs($this->admin)->get("/payroll/structures/{$this->asha->id}")->assertOk()->assertSee('HRA');
    }

    public function test_structure_validation(): void
    {
        $url = "/payroll/structures/{$this->asha->id}";
        $base = ['effective_from' => '2026-01-01', 'basic_salary' => '1000'];
        $r = $this->actingAs($this->admin);

        $r->put($url, ['basic_salary' => '1000'])->assertSessionHasErrors('effective_from');
        $r->put($url, ['effective_from' => '2026-01-01'])->assertSessionHasErrors('basic_salary');
        $r->put($url, ['basic_salary' => '-5'] + $base)->assertSessionHasErrors('basic_salary');
        $r->put($url, ['basic_salary' => '10.123'] + $base)->assertSessionHasErrors('basic_salary');
        $r->put($url, $base + ['lines' => [['name' => 'X', 'kind' => 'bonus', 'calc_type' => 'fixed', 'value' => '5']]])->assertSessionHasErrors('lines.0.kind');
        $r->put($url, $base + ['lines' => [['name' => 'X', 'kind' => 'earning', 'calc_type' => 'percent_of_basic', 'value' => '150']]])->assertSessionHasErrors('lines.0.value');
        $r->put($url, $base + ['lines' => [['name' => 'X', 'kind' => 'earning', 'calc_type' => 'tax', 'value' => '5']]])->assertSessionHasErrors('lines.0.calc_type');
        $this->assertSame(0, PayrollStructure::count());
    }

    public function test_a_structure_used_by_payroll_is_never_edited_but_a_later_one_applies(): void
    {
        $entry = $this->approved();
        $this->assertSame('30000.00', $entry->basic_salary);

        $this->actingAs($this->admin)->put("/payroll/structures/{$this->asha->id}", ['effective_from' => '2026-01-01', 'basic_salary' => '99999'])
            ->assertSessionHasErrors('effective_from');
        $this->assertSame('30000.00', PayrollStructure::first()->basic_salary);

        $this->actingAs($this->admin)->put("/payroll/structures/{$this->asha->id}", ['effective_from' => '2026-12-01', 'basic_salary' => '33000'])->assertSessionHasNoErrors();
        $this->assertSame(2, PayrollStructure::count());
        $this->assertSame('30000.00', $entry->fresh()->basic_salary);   // November's payslip did not move

        $service = app(PayrollStructureService::class);
        $this->assertSame('30000.00', $service->applicableFor($this->asha, Carbon::parse('2026-11-01'))->basic_salary);
        $this->assertSame('33000.00', $service->applicableFor($this->asha, Carbon::parse('2026-12-01'))->basic_salary);
    }

    // --- generation ------------------------------------------------------------------------

    public function test_generating_payroll_makes_a_draft_and_never_marks_anything_paid(): void
    {
        $this->structure($this->asha, '30000.00', [['name' => 'Canteen', 'kind' => 'deduction', 'calc_type' => 'fixed', 'value' => '500']]);
        $ravi = Employee::factory()->create(['name' => 'Ravi Kumar']);
        $this->structure($ravi, '20000.00');

        $this->generate()->assertSessionHasNoErrors()->assertRedirect();

        $run = PayrollRun::firstOrFail();
        $this->assertSame(PayrollStatus::Draft, $run->status);
        $this->assertSame(2, $run->employee_count);
        $this->assertSame('50000.00', $run->total_gross);
        $this->assertSame('500.00', $run->total_deductions);
        $this->assertSame('49500.00', $run->total_net);
        $this->assertSame(2, PayrollEntry::where('status', 'draft')->count());
        $this->assertSame(0, SalaryPayment::count());   // generating is not paying
        $this->assertNull($this->entryOf($this->asha)->salary_payment_id);
    }

    public function test_employees_without_a_structure_inactive_or_not_yet_joined_are_skipped(): void
    {
        $this->structure($this->asha);
        Employee::factory()->create(['name' => 'No Structure']);
        $inactive = Employee::factory()->create(['is_active' => false]);
        $this->structure($inactive);
        $later = Employee::factory()->create(['joining_date' => '2026-12-01']);
        $this->structure($later);

        $this->generate()->assertSessionHas('info');

        $this->assertSame([$this->asha->id], PayrollEntry::pluck('employee_id')->all());
    }

    public function test_cannot_generate_when_nobody_is_eligible_or_for_a_future_month(): void
    {
        $this->generate()->assertSessionHasErrors('payroll');   // nobody has a structure
        $this->structure($this->asha);
        $this->generate(month: '2027-02')->assertSessionHasErrors('month');
        $this->generate(month: 'nonsense')->assertSessionHasErrors('month');
        $this->assertSame(0, PayrollRun::count());
    }

    public function test_the_same_employee_and_month_cannot_be_generated_twice(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $this->generate()->assertSessionHasErrors('payroll');

        $this->assertSame(1, PayrollEntry::count());
        $this->assertSame(1, PayrollRun::count());
    }

    public function test_the_database_itself_rejects_a_duplicate_live_entry(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $entry = PayrollEntry::firstOrFail();

        $this->expectException(UniqueConstraintViolationException::class);
        $copy = $entry->replicate();
        $copy->branch_id = $entry->branch_id;
        $copy->save();
    }

    public function test_a_later_run_only_adds_employees_that_were_missing(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $late = Employee::factory()->create(['name' => 'Late Setup']);
        $this->structure($late);

        $this->generate()->assertSessionHasNoErrors();

        $this->assertSame(2, PayrollRun::count());
        $this->assertSame(2, PayrollEntry::count());   // Asha once, Late Setup once
        $this->assertSame(1, PayrollEntry::where('employee_id', $this->asha->id)->count());
    }

    public function test_generation_uses_attendance(): void
    {
        $this->structure($this->asha);
        $this->mark($this->asha, '2026-11-03', AttendanceStatus::Absent);

        $this->generate();

        $e = $this->entryOf($this->asha);
        $this->assertSame('29.0', $e->payable_days);
        $this->assertSame('29000.00', $e->net_pay);
        $this->assertSame(1, $e->absent_days);
    }

    // --- workflow ------------------------------------------------------------------------

    public function test_full_workflow_draft_reviewed_approved_paid(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $run = PayrollRun::firstOrFail();

        // approve before review is refused
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve")->assertSessionHasErrors('payroll');
        $this->assertSame(PayrollStatus::Draft, $run->fresh()->status);

        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review")->assertSessionHasNoErrors();
        $this->assertSame(PayrollStatus::Reviewed, $run->fresh()->status);
        $this->assertSame(PayrollStatus::Reviewed, $this->entryOf($this->asha)->status);

        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve")->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(PayrollStatus::Approved, $run->status);
        $this->assertSame($this->admin->id, $run->approved_by);
        $this->assertSame(0, SalaryPayment::count());   // approval is not payment

        $entry = $this->entryOf($this->asha);
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData(['mode' => 'upi', 'reference_no' => 'UTR123']))->assertSessionHasNoErrors();

        $entry->refresh();
        $this->assertSame(PayrollStatus::Paid, $entry->status);
        $payment = SalaryPayment::firstOrFail();
        $this->assertSame($payment->id, $entry->salary_payment_id);
        $this->assertSame('30000.00', $payment->amount);
        $this->assertSame($this->asha->id, $payment->employee_id);
        $this->assertSame('2026-11-01', $payment->for_month->toDateString());
        $this->assertSame('UTR123', $payment->reference_no);
        $this->assertSame(PayrollStatus::Paid, $run->fresh()->status);   // every entry is paid

        // the existing salary list and report see it: one ledger
        $this->actingAs($this->admin)->get('/reports/salary')->assertOk()->assertSee('Asha Nair');
    }

    public function test_review_can_be_reopened_and_a_draft_can_be_adjusted_and_refreshed(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $run = PayrollRun::firstOrFail();
        $entry = $this->entryOf($this->asha);

        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/adjustments", ['name' => 'Festival bonus', 'kind' => 'earning', 'amount' => '2000'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/adjustments", ['name' => 'Advance recovery', 'kind' => 'deduction', 'amount' => '500.50'])->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame('32000.00', $entry->total_earnings);
        $this->assertSame('500.50', $entry->total_deductions);
        $this->assertSame('31499.50', $entry->net_pay);
        $this->assertSame('31499.50', $run->fresh()->total_net);

        // an absence is recorded afterwards; refresh recalculates and keeps the adjustments
        $this->mark($this->asha, '2026-11-05', AttendanceStatus::Absent);
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/refresh")->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame('29.0', $entry->payable_days);
        $this->assertSame('30499.50', $entry->net_pay);
        $this->assertSame(2, $entry->lines()->where('source', 'adjustment')->count());

        $line = $entry->lines()->where('name', 'Advance recovery')->first();
        $this->actingAs($this->admin)->delete("/payroll/entries/{$entry->id}/adjustments/{$line->id}")->assertSessionHasNoErrors();
        $this->assertSame('31000.00', $entry->fresh()->net_pay);

        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review");
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/refresh")->assertSessionHasErrors('payroll');   // reviewed = not editable
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(PayrollStatus::Draft, $run->fresh()->status);
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/refresh")->assertSessionHasNoErrors();
    }

    public function test_approval_is_blocked_when_net_pay_is_negative(): void
    {
        $this->structure($this->asha, '1000.00');
        $this->generate();
        $entry = $this->entryOf($this->asha);
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/adjustments", ['name' => 'Recovery', 'kind' => 'deduction', 'amount' => '5000']);
        $run = PayrollRun::firstOrFail();
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review");

        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve")->assertSessionHasErrors('payroll');
        $this->assertSame(PayrollStatus::Reviewed, $run->fresh()->status);
    }

    public function test_payment_validation_and_double_payment_guard(): void
    {
        $entry = $this->approved();
        $pay = fn (array $d) => $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $d);

        $pay([])->assertSessionHasErrors(['payment_date', 'mode']);
        $pay($this->payData(['payment_date' => '2027-01-01']))->assertSessionHasErrors('payment_date');
        $pay($this->payData(['mode' => 'upi']))->assertSessionHasErrors('reference_no');   // non-cash needs a reference
        $pay($this->payData(['mode' => 'crypto']))->assertSessionHasErrors('mode');
        $this->assertSame(0, SalaryPayment::count());

        $pay($this->payData())->assertSessionHasNoErrors();
        $pay($this->payData())->assertSessionHasErrors('payroll');   // already paid
        $this->assertSame(1, SalaryPayment::count());
    }

    public function test_paying_over_an_existing_manual_salary_entry_needs_confirmation(): void
    {
        $this->actingAs($this->admin)->post('/salary-payments', ['employee_id' => $this->asha->id, 'payment_date' => '2026-12-01', 'for_month' => '2026-11', 'amount' => '10000', 'mode' => 'cash'])->assertSessionHasNoErrors();
        $entry = $this->approved();

        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertSessionHasErrors('confirm_existing');
        $this->assertSame(1, SalaryPayment::count());

        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData(['confirm_existing' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(2, SalaryPayment::count());
    }

    public function test_paying_requires_an_approved_entry(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $entry = $this->entryOf($this->asha);

        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertSessionHasErrors('payroll');
        $this->assertSame(0, SalaryPayment::count());
        $this->assertSame(PayrollStatus::Draft, $entry->fresh()->status);
    }

    public function test_a_zero_net_entry_has_nothing_to_pay_and_settles_the_run(): void
    {
        $this->structure($this->asha, '1000.00', [['name' => 'Recovery', 'kind' => 'deduction', 'calc_type' => 'fixed', 'value' => '1000']]);
        $this->generate();
        $run = PayrollRun::firstOrFail();
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review");
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve")->assertSessionHasNoErrors();

        $entry = $this->entryOf($this->asha);
        $this->assertSame('0.00', $entry->net_pay);
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertSessionHasErrors('payroll');
        $this->assertSame(PayrollStatus::Paid, $run->fresh()->status);   // nothing left to pay
        $this->assertSame(0, SalaryPayment::count());
    }

    // --- immutability and reversal -------------------------------------------------------------

    public function test_approved_payroll_cannot_be_changed_by_any_route(): void
    {
        $entry = $this->approved();

        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/refresh")->assertSessionHasErrors('payroll');
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/adjustments", ['name' => 'Sneaky', 'kind' => 'earning', 'amount' => '999'])->assertSessionHasErrors('payroll');
        $this->actingAs($this->admin)->post('/payroll/runs/'.$entry->payroll_run_id.'/reopen')->assertSessionHasErrors('payroll');
        $this->actingAs($this->admin)->post("/payroll/runs/{$entry->payroll_run_id}/review")->assertSessionHasErrors('payroll');

        $this->assertSame('30000.00', $entry->fresh()->net_pay);
        $this->assertSame(PayrollStatus::Approved, $entry->fresh()->status);
    }

    public function test_the_model_refuses_to_rewrite_approved_payroll_or_its_lines(): void
    {
        $this->structure($this->asha, '30000.00', [['name' => 'HRA', 'kind' => 'earning', 'calc_type' => 'fixed', 'value' => '1000']]);
        $this->generate();
        $run = PayrollRun::firstOrFail();
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review");
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve");
        $entry = $this->entryOf($this->asha);

        $failures = 0;
        foreach ([
            fn () => $entry->update(['net_pay' => '99999.00']),
            fn () => $entry->update(['status' => PayrollStatus::Draft]),
            fn () => $entry->update(['basic_salary' => '1.00']),
            fn () => $entry->lines()->first()->update(['amount' => '1.00']),
            fn () => $entry->lines()->first()->delete(),
            fn () => $entry->lines()->create(['source' => 'adjustment', 'name' => 'x', 'kind' => 'earning', 'calc_type' => 'fixed', 'rate' => 1, 'amount' => 1]),
            fn () => $entry->delete(),
        ] as $attempt) {
            try {
                $attempt();
            } catch (LogicException) {
                $failures++;
            }
        }

        $this->assertSame(7, $failures);
        $this->assertSame('31000.00', $entry->fresh()->net_pay);
    }

    public function test_a_paid_entry_is_frozen_too(): void
    {
        $entry = $this->approved();
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData());
        $entry->refresh();

        $this->expectException(LogicException::class);
        $entry->update(['net_pay' => '1.00']);
    }

    public function test_approved_payroll_is_reversed_with_a_reason_and_can_be_generated_again(): void
    {
        $entry = $this->approved();
        $run = $entry->run;

        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/reverse", [])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/reverse", ['reason' => 'abc'])->assertSessionHasErrors('reason');
        $this->assertSame(PayrollStatus::Approved, $run->fresh()->status);

        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/reverse", ['reason' => 'Wrong attendance used'])->assertSessionHasNoErrors();

        $entry->refresh();
        $this->assertSame(PayrollStatus::Reversed, $entry->status);
        $this->assertNull($entry->active_key);
        $this->assertSame('Wrong attendance used', $entry->reversal_reason);
        $this->assertSame(PayrollStatus::Reversed, $run->fresh()->status);
        $this->assertSame('30000.00', $entry->net_pay);   // history keeps the figures
        $this->assertTrue(ActivityLog::where('subject_type', 'payroll_entry')->where('event', 'reversed')->exists());

        $this->generate()->assertSessionHasNoErrors();   // the month can be generated again
        $this->assertSame(2, PayrollEntry::where('employee_id', $this->asha->id)->count());
        $this->assertSame(1, PayrollEntry::where('employee_id', $this->asha->id)->whereNotNull('active_key')->count());
    }

    public function test_paid_salary_cannot_be_reversed_but_unpaid_entries_in_the_same_run_can(): void
    {
        $ravi = Employee::factory()->create(['name' => 'Ravi Kumar']);
        $this->structure($ravi, '20000.00');
        $asha = $this->approved();   // asha + ravi in one run
        $raviEntry = $this->entryOf($ravi);
        $this->actingAs($this->admin)->post("/payroll/entries/{$asha->id}/pay", $this->payData());

        $this->actingAs($this->admin)->post("/payroll/entries/{$asha->id}/reverse", ['reason' => 'Paid by mistake'])->assertSessionHasErrors('payroll');
        $this->actingAs($this->admin)->post("/payroll/runs/{$asha->payroll_run_id}/reverse", ['reason' => 'Whole run is wrong'])->assertSessionHasErrors('payroll');
        $this->assertSame(PayrollStatus::Paid, $asha->fresh()->status);

        $this->actingAs($this->admin)->post("/payroll/entries/{$raviEntry->id}/reverse", ['reason' => 'Ravi resigned'])->assertSessionHasNoErrors();
        $this->assertSame(PayrollStatus::Reversed, $raviEntry->fresh()->status);
        $this->assertSame(PayrollStatus::Paid, $asha->run->fresh()->status);   // the only live entry is paid
        $this->assertSame(1, $asha->run->fresh()->employee_count);
    }

    public function test_a_draft_can_be_discarded_by_a_manager(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $run = PayrollRun::firstOrFail();

        $manager = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.manage');
        $this->actingAs($manager)->post("/payroll/runs/{$run->id}/reverse", ['reason' => 'Generated by mistake'])->assertSessionHasNoErrors();

        $this->assertSame(PayrollStatus::Reversed, $run->fresh()->status);
        $this->assertSame(PayrollStatus::Reversed, PayrollEntry::first()->status);
    }

    // --- permissions ---------------------------------------------------------------------------

    public function test_receptionist_and_doctor_cannot_open_payroll_screens(): void
    {
        $entry = $this->approved();
        $urls = ['/payroll', '/payroll/structures', "/payroll/structures/{$this->asha->id}", '/payroll/runs/create', "/payroll/runs/{$entry->payroll_run_id}", "/payroll/entries/{$entry->id}", "/payroll/payslips/{$entry->id}", "/payroll/payslips/{$entry->id}/pdf"];

        foreach (['receptionist', 'doctor'] as $role) {
            $r = $this->as($role);
            foreach ($urls as $url) {
                $r->get($url)->assertForbidden();
            }
            $r->post('/payroll/runs', ['month' => self::MONTH])->assertForbidden();
            $r->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertForbidden();
            $r->post("/payroll/runs/{$entry->payroll_run_id}/approve")->assertForbidden();
            $r->put("/payroll/structures/{$this->asha->id}", ['effective_from' => '2026-01-01', 'basic_salary' => '1'])->assertForbidden();
        }
        $this->assertSame('30000.00', PayrollStructure::first()->basic_salary);
    }

    public function test_each_payroll_right_is_separate(): void
    {
        $this->structure($this->asha);
        $viewer = User::factory()->create()->givePermissionTo('payroll.view');
        $manager = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.manage');
        $approver = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.approve');
        $payer = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.pay');

        $this->actingAs($viewer)->get('/payroll')->assertOk();
        $this->actingAs($viewer)->post('/payroll/runs', ['month' => self::MONTH])->assertForbidden();   // viewing is not managing
        $this->actingAs($viewer)->get("/payroll/structures/{$this->asha->id}")->assertOk()->assertDontSee('Save salary structure');

        $this->generate($manager)->assertSessionHasNoErrors();
        $run = PayrollRun::firstOrFail();
        $this->actingAs($manager)->post("/payroll/runs/{$run->id}/review")->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/payroll/runs/{$run->id}/approve")->assertForbidden();         // manager cannot approve
        $this->actingAs($approver)->post("/payroll/runs/{$run->id}/review")->assertForbidden();         // approver cannot review/generate
        $this->actingAs($approver)->post("/payroll/runs/{$run->id}/approve")->assertSessionHasNoErrors();

        $entry = $this->entryOf($this->asha);
        $this->actingAs($manager)->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertForbidden();   // paying is its own right
        $this->actingAs($approver)->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertForbidden();
        $this->actingAs($payer)->post("/payroll/entries/{$entry->id}/pay", $this->payData())->assertSessionHasNoErrors();
        $this->assertSame(1, SalaryPayment::count());

        $this->actingAs($payer)->post("/payroll/runs/{$run->id}/approve")->assertForbidden();
    }

    public function test_a_manager_cannot_reverse_approved_payroll_only_an_approver_can(): void
    {
        $entry = $this->approved();
        $manager = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.manage');
        $approver = User::factory()->create()->givePermissionTo('payroll.view', 'payroll.approve');

        $this->actingAs($manager)->post("/payroll/runs/{$entry->payroll_run_id}/reverse", ['reason' => 'Trying my luck'])->assertForbidden();
        $this->actingAs($manager)->post("/payroll/entries/{$entry->id}/reverse", ['reason' => 'Trying my luck'])->assertForbidden();
        $this->assertSame(PayrollStatus::Approved, $entry->fresh()->status);

        $this->actingAs($approver)->post("/payroll/entries/{$entry->id}/reverse", ['reason' => 'Wrong amount found'])->assertSessionHasNoErrors();
        $this->assertSame(PayrollStatus::Reversed, $entry->fresh()->status);
    }

    // --- payslips ---------------------------------------------------------------------------------

    public function test_admin_opens_the_payslip_and_the_pdf(): void
    {
        $this->structure($this->asha, '30000.00', [['name' => 'HRA', 'kind' => 'earning', 'calc_type' => 'fixed', 'value' => '1000']]);
        $this->generate();
        $entry = $this->entryOf($this->asha);

        $this->actingAs($this->admin)->get("/payroll/payslips/{$entry->id}")->assertOk()
            ->assertSee('PAYSLIP')->assertSee('Asha Nair')->assertSee('HRA')->assertSee('₹31,000.00')->assertSee('DRAFT');

        $pdf = $this->actingAs($this->admin)->get("/payroll/payslips/{$entry->id}/pdf")->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent() ?: ob_get_clean() ?: '');
    }

    public function test_an_employee_sees_only_their_own_approved_payslip(): void
    {
        $login = User::factory()->create(['name' => 'Asha Login'])->assignRole('receptionist');
        $this->asha->update(['user_id' => $login->id]);
        $ravi = Employee::factory()->create(['name' => 'Ravi Kumar']);
        $this->structure($ravi, '20000.00');
        $this->structure($this->asha);
        $this->generate();
        $mine = $this->entryOf($this->asha);
        $his = $this->entryOf($ravi);

        // draft: not visible to the employee
        $this->actingAs($login)->get("/payroll/payslips/{$mine->id}")->assertForbidden();
        $this->actingAs($login)->get('/payroll/my-payslips')->assertOk()->assertDontSee('₹30,000.00');

        $run = PayrollRun::firstOrFail();
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/review");
        $this->actingAs($this->admin)->post("/payroll/runs/{$run->id}/approve");

        $this->actingAs($login)->get("/payroll/payslips/{$mine->id}")->assertOk()->assertSee('Asha Nair');
        $this->actingAs($login)->get("/payroll/payslips/{$mine->id}/pdf")->assertOk();
        $this->actingAs($login)->get('/payroll/my-payslips')->assertOk()->assertSee('₹30,000.00')->assertDontSee('₹20,000.00');
        $this->actingAs($login)->get("/payroll/payslips/{$his->id}")->assertForbidden();           // someone else's
        $this->actingAs($login)->get("/payroll/payslips/{$his->id}/pdf")->assertForbidden();
        $this->actingAs($login)->get("/payroll/entries/{$mine->id}")->assertForbidden();           // the management page stays closed
        $this->actingAs($login)->get('/payroll')->assertForbidden();
    }

    public function test_a_login_without_the_self_right_or_without_an_employee_record_sees_nothing(): void
    {
        $entry = $this->approved();
        $this->asha->update(['user_id' => ($u = User::factory()->create())->id]);   // linked, but has no role/permissions

        $this->actingAs($u)->get("/payroll/payslips/{$entry->id}")->assertForbidden();
        $this->actingAs($u)->get('/payroll/my-payslips')->assertForbidden();
        $this->as('doctor')->get('/payroll/my-payslips')->assertOk()->assertSee('No approved payslips');   // has the right, no employee record
    }

    // --- screens ---------------------------------------------------------------------------------------

    public function test_screens_render_and_the_lists_work(): void
    {
        $entry = $this->approved();
        $a = $this->actingAs($this->admin);

        $a->get('/payroll')->assertOk()->assertSee('Generate payroll');
        $a->get('/payroll/runs/create')->assertOk()->assertSee('Salary month');
        $a->get("/payroll/runs/{$entry->payroll_run_id}")->assertOk()->assertSee('Asha Nair')->assertSee('Approved');
        $a->get("/payroll/entries/{$entry->id}")->assertOk()->assertSee('Record payment')->assertSee('Net pay');
        $a->get('/payroll/structures')->assertOk();
        $a->get('/payroll/my-payslips')->assertOk();   // admin has every permission, so the page exists
        $a->get("/employees/{$this->asha->id}")->assertOk()->assertSee('Salary structure');

        $this->dt('/payroll', ['period_month', 'branch', 'employee_count', 'total_gross', 'total_deductions', 'total_net', 'status', 'actions'], '', ['status' => 'approved'], ['status'], 0, 'desc')
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertSee('\u20b930,000.00', false);
        $this->dt('/payroll', ['period_month', 'branch', 'employee_count', 'total_gross', 'total_deductions', 'total_net', 'status', 'actions'], '', ['status' => 'draft'])
            ->assertJsonPath('recordsFiltered', 0);
        $this->dt('/payroll/structures', ['employee_code', 'name', 'basic', 'effective', 'actions'], 'Asha', [], ['basic', 'effective'])
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertSee('\u20b930,000.00', false);
        $this->dt('/payroll/structures', ['employee_code', 'name', 'basic', 'effective', 'actions'], '', ['state' => 'missing'], ['basic', 'effective'])
            ->assertJsonPath('recordsFiltered', 0);
    }

    public function test_the_sidebar_shows_payroll_only_to_those_who_may_use_it(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')->assertSee('Salary structures')->assertSee('>Payroll<', false);
        $this->as('receptionist')->get('/dashboard')->assertDontSee('Salary structures')->assertSee('My payslips');
    }

    // --- reports ---------------------------------------------------------------------------------------

    public function test_payroll_reports_by_employee_and_branch(): void
    {
        $this->approved();
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $ravi = $this->in($north, fn () => Employee::factory()->create(['name' => 'Ravi North']));
        $this->structure($ravi, '20000.00');
        $this->admin->branches()->attach($north->id);
        $this->actingAs($this->admin)->withSession(['branch_id' => $north->id])->post('/payroll/runs', ['month' => self::MONTH])->assertSessionHasNoErrors();
        $northRun = PayrollRun::where('branch_id', $north->id)->firstOrFail();
        $this->actingAs($this->admin)->withSession(['branch_id' => $north->id])->post("/payroll/runs/{$northRun->id}/review");
        $this->actingAs($this->admin)->withSession(['branch_id' => $north->id])->post("/payroll/runs/{$northRun->id}/approve");

        $all = fn () => $this->actingAs($this->admin)->withSession(['branch_id' => 'all']);
        $q = '?from=2026-11-01&to=2026-11-30';

        $all()->get("/reports/payroll-employee$q")->assertOk()->assertSee('Asha Nair')->assertSee('Ravi North')->assertSee('₹50,000.00');
        $all()->get("/reports/payroll-branch$q")->assertOk()->assertSee('North Branch')->assertSee('₹30,000.00')->assertSee('₹20,000.00');
        $all()->get("/reports/payroll-employee$q&employee_id={$this->asha->id}")->assertOk()->assertSee('₹30,000.00')->assertDontSee('₹20,000.00');
        $all()->get("/reports/payroll-employee$q&status=paid")->assertOk()->assertDontSee('₹30,000.00');   // nothing is paid yet
        $all()->get("/reports/payroll-employee/excel$q")->assertOk();
        $all()->get("/reports/payroll-branch/pdf$q")->assertOk();

        // a single-branch view only counts that branch
        $this->actingAs($this->admin)->withSession(['branch_id' => $this->main->id])->get("/reports/payroll-employee$q")->assertSee('Asha Nair')->assertDontSee('Ravi North');
        // other months have nothing
        $this->actingAs($this->admin)->get('/reports/payroll-employee?from=2026-09-01&to=2026-09-30')->assertDontSee('₹30,000.00');
    }

    public function test_payroll_reports_are_hidden_without_the_payroll_right(): void
    {
        $this->approved();
        $analyst = User::factory()->create()->givePermissionTo('reports.view');

        $this->actingAs($analyst)->get('/reports')->assertOk()->assertSee('Salary Payments')->assertDontSee('Payroll: Employee-wise');
        $this->actingAs($analyst)->get('/reports/payroll-employee')->assertForbidden();
        $this->actingAs($analyst)->get('/reports/payroll-branch/excel')->assertForbidden();
        $this->actingAs($analyst)->get('/reports/payroll-employee/pdf')->assertForbidden();

        $analyst->givePermissionTo('payroll.view');
        $this->actingAs($analyst)->get('/reports/payroll-employee')->assertOk();
        $this->actingAs($this->admin)->get('/reports')->assertSee('Payroll: Employee-wise')->assertSee('Payroll: Branch-wise');
    }

    // --- existing salary payments --------------------------------------------------------------------------

    public function test_a_payment_made_from_payroll_cannot_be_edited_or_deleted_in_the_salary_screen(): void
    {
        $entry = $this->approved();
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData());
        $payment = SalaryPayment::firstOrFail();

        $this->actingAs($this->admin)->get("/salary-payments/{$payment->id}/edit")->assertRedirect('/salary-payments');
        $this->actingAs($this->admin)->put("/salary-payments/{$payment->id}", ['employee_id' => $this->asha->id, 'payment_date' => '2026-12-10', 'for_month' => '2026-11', 'amount' => '1', 'mode' => 'cash'])->assertRedirect('/salary-payments');
        $this->actingAs($this->admin)->delete("/salary-payments/{$payment->id}")->assertRedirect('/salary-payments');

        $this->assertSame('30000.00', $payment->fresh()->amount);
        $this->assertNull($payment->fresh()->deleted_at);
    }

    public function test_manual_salary_payments_still_work_as_before(): void
    {
        $this->actingAs($this->admin)->post('/salary-payments', ['employee_id' => $this->asha->id, 'payment_date' => '2026-12-01', 'for_month' => '2026-11', 'amount' => '5000', 'mode' => 'cash'])->assertSessionHasNoErrors();
        $payment = SalaryPayment::firstOrFail();

        $this->actingAs($this->admin)->get("/salary-payments/{$payment->id}/edit")->assertOk();
        $this->actingAs($this->admin)->put("/salary-payments/{$payment->id}", ['employee_id' => $this->asha->id, 'payment_date' => '2026-12-01', 'for_month' => '2026-11', 'amount' => '6000', 'mode' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('6000.00', $payment->fresh()->amount);
        $this->actingAs($this->admin)->delete("/salary-payments/{$payment->id}");
        $this->assertSoftDeleted($payment);
    }

    // --- audit ---------------------------------------------------------------------------------------------------

    public function test_every_workflow_step_leaves_an_audit_trail(): void
    {
        $entry = $this->approved();
        $this->actingAs($this->admin)->post("/payroll/entries/{$entry->id}/pay", $this->payData());

        $events = ActivityLog::where('subject_type', 'payroll_entry')->where('subject_id', $entry->id)->pluck('event')->all();
        foreach (['created', 'reviewed', 'approved', 'paid'] as $event) {
            $this->assertContains($event, $events);
        }
        $runEvents = ActivityLog::where('subject_type', 'payroll_run')->pluck('event')->all();
        $this->assertContains('approved', $runEvents);
        $this->assertTrue(ActivityLog::where('subject_type', 'salary_payment')->exists());
        $this->actingAs($this->admin)->get('/audit-log')->assertOk()->assertSee('Payroll entry');
    }

    // --- isolation ------------------------------------------------------------------------------------------------------

    /** @return array{org: Organization, branch: Branch, admin: User, employee: Employee} */
    private function otherClinic(): array
    {
        $org = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branch = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
        $admin = User::factory()->create(['name' => 'Admin B', 'organization_id' => $org->id])->assignRole('admin');
        $admin->branches()->attach($branch->id);
        $employee = $this->in($branch, fn () => Employee::factory()->create(['name' => 'Beta Person', 'employee_code' => 'EMP-001']));
        $this->structure($employee, '40000.00');

        return compact('org', 'branch', 'admin', 'employee');
    }

    public function test_one_clinic_never_sees_or_touches_anothers_payroll(): void
    {
        $b = $this->otherClinic();
        $this->structure($this->asha);

        // each clinic generates its own: the other's employees never appear
        $this->generate();
        $this->generate($b['admin'])->assertSessionHasNoErrors();
        $this->assertSame(2, PayrollEntry::count());
        $mine = $this->entryOf($this->asha);
        $theirs = $this->entryOf($b['employee']);
        $this->assertNotSame($mine->organization_id, $theirs->organization_id);
        $this->assertSame($b['org']->id, $theirs->organization_id);
        $this->assertSame($b['branch']->id, $theirs->branch_id);

        $a = $this->actingAs($this->admin);
        $a->get("/payroll/entries/{$theirs->id}")->assertNotFound();
        $a->get("/payroll/runs/{$theirs->payroll_run_id}")->assertNotFound();
        $a->get("/payroll/payslips/{$theirs->id}")->assertNotFound();
        $a->get("/payroll/payslips/{$theirs->id}/pdf")->assertNotFound();
        $a->get("/payroll/structures/{$b['employee']->id}")->assertNotFound();
        $a->put("/payroll/structures/{$b['employee']->id}", ['effective_from' => '2026-01-01', 'basic_salary' => '1'])->assertNotFound();
        $a->post("/payroll/entries/{$theirs->id}/pay", $this->payData())->assertNotFound();
        $a->post("/payroll/entries/{$theirs->id}/refresh")->assertNotFound();
        $a->post("/payroll/runs/{$theirs->payroll_run_id}/approve")->assertNotFound();
        $a->post("/payroll/runs/{$theirs->payroll_run_id}/reverse", ['reason' => 'Not mine to reverse'])->assertNotFound();
        $this->assertSame(PayrollStatus::Draft, $theirs->fresh()->status);

        $a->get('/payroll/structures?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 50]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertDontSee('Beta Person')->assertSee('Asha Nair');
        $this->dt('/payroll', ['period_month', 'status'], '')->assertJsonPath('recordsTotal', 1);
        $a->get('/reports/payroll-employee?from=2026-11-01&to=2026-11-30&status=all')->assertDontSee('Beta Person')->assertSee('Asha Nair');
    }

    public function test_a_payroll_line_of_another_entry_cannot_be_removed_through_my_entry(): void
    {
        $this->structure($this->asha);
        $ravi = Employee::factory()->create();
        $this->structure($ravi, '20000.00');
        $this->generate();
        $svc = app(PayrollService::class);
        $mine = $this->entryOf($this->asha);
        $his = $this->entryOf($ravi);
        $this->in($this->main, fn () => $svc->addAdjustment($his, 'Bonus', PayrollComponentKind::Earning, '100'));
        $line = PayrollEntryLine::where('payroll_entry_id', $his->id)->where('source', 'adjustment')->firstOrFail();

        $this->actingAs($this->admin)->delete("/payroll/entries/{$mine->id}/adjustments/{$line->id}")->assertSessionHasErrors('payroll');
        $this->assertNotNull($line->fresh());
    }

    public function test_branch_isolation_in_generation_and_access(): void
    {
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $nina = $this->in($north, fn () => Employee::factory()->create(['name' => 'Nina North']));
        $this->structure($nina, '18000.00');
        $this->structure($this->asha);

        // generating in the main branch only covers the main branch's staff
        $this->generate();
        $this->assertSame([$this->asha->id], PayrollEntry::pluck('employee_id')->all());
        $mainEntry = PayrollEntry::firstOrFail();
        $this->assertSame($this->main->id, $mainEntry->branch_id);

        // a user who works only in North cannot reach main's payroll, structures or payslips
        $northUser = $this->payrollUser($north);
        $n = $this->actingAs($northUser);
        $n->get("/payroll/entries/{$mainEntry->id}")->assertNotFound();
        $n->get("/payroll/runs/{$mainEntry->payroll_run_id}")->assertNotFound();
        $n->get("/payroll/payslips/{$mainEntry->id}")->assertNotFound();
        $n->get("/payroll/structures/{$this->asha->id}")->assertNotFound();
        $n->post("/payroll/runs/{$mainEntry->payroll_run_id}/review")->assertNotFound();

        // ...and generating there covers only North's staff, in a separate run
        $this->generate($northUser)->assertSessionHasNoErrors();
        $this->assertSame(2, PayrollEntry::count());
        $northEntry = $this->entryOf($nina);
        $this->assertSame($north->id, $northEntry->branch_id);
        $this->assertSame($north->id, $northEntry->run->branch_id);
        $mainUser = $this->payrollUser($this->main);   // works only in the main branch
        $this->actingAs($mainUser)->get("/payroll/entries/{$northEntry->id}")->assertNotFound();
        $this->actingAs($mainUser)->get("/payroll/entries/{$mainEntry->id}")->assertOk();

        // the payment made from North's payroll belongs to North's branch
        $run = $northEntry->run;
        $this->actingAs($northUser)->post("/payroll/runs/{$run->id}/review");
        $this->actingAs($northUser)->post("/payroll/runs/{$run->id}/approve");
        $this->actingAs($northUser)->post("/payroll/entries/{$northEntry->id}/pay", $this->payData());
        $this->assertSame($north->id, SalaryPayment::firstOrFail()->branch_id);
    }

    public function test_generating_payroll_needs_one_specific_branch(): void
    {
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->admin->branches()->attach($north->id);
        $this->structure($this->asha);

        $this->actingAs($this->admin)->withSession(['branch_id' => 'all'])->post('/payroll/runs', ['month' => self::MONTH])->assertSessionHasErrors('payroll');
        $this->assertSame(0, PayrollRun::count());
    }

    public function test_approval_by_a_user_in_another_clinic_is_impossible_through_the_service_too(): void
    {
        $this->structure($this->asha);
        $this->generate();
        $b = $this->otherClinic();

        $this->in($b['branch'], function () {
            $this->expectException(ModelNotFoundException::class);
            app(PayrollService::class)->review(PayrollRun::query()->withoutGlobalScopes()->firstOrFail(), User::factory()->create());
        });
    }

    public function test_service_guard_for_all_branches_scope(): void
    {
        $current = app(CurrentBranch::class);
        $current->set(null, $this->main);
        try {
            $this->expectException(ValidationException::class);
            app(PayrollService::class)->generate(Carbon::parse('2026-11-01'));
        } finally {
            $current->clear();
        }
    }
}
