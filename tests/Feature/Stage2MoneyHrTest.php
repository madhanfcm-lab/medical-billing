<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PayrollStatus;
use App\Http\Middleware\ResolveBranch;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Services\PayrollCalculator;
use App\Services\PayrollStructureService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Stage 2 fixes: employee-branch stamping, double-salary guard, attendance times, employee lifecycle. */
class Stage2MoneyHrTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $north;

    private Employee $nina;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'address' => '9 North Road', 'phone' => '0201111111', 'is_active' => true]);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->nina = $this->in($this->north, fn () => Employee::factory()->create(['name' => 'Nina North', 'joining_date' => '2026-01-01']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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

    private function allMode(): static
    {
        return $this->actingAs($this->admin)->withSession([ResolveBranch::SESSION_KEY => 'all']);
    }

    private function liveEntry(PayrollStatus $status = PayrollStatus::Approved): PayrollEntry
    {
        $run = $this->in($this->north, fn () => PayrollRun::query()->create(['period_month' => '2026-11-01', 'status' => $status->value]));

        return $this->in($this->north, fn () => PayrollEntry::query()->create([
            'payroll_run_id' => $run->id, 'employee_id' => $this->nina->id, 'period_month' => '2026-11-01', 'status' => $status->value,
            'active_key' => $status === PayrollStatus::Reversed ? null : 1, 'period_days' => 30, 'payable_window_days' => 30, 'basic_salary' => 30000, 'earned_basic' => 30000, 'total_earnings' => 30000,
            'total_deductions' => 0, 'net_pay' => 30000, 'payable_days' => 30,
        ]));
    }

    // --- D1 ------------------------------------------------------------------------------------------------------

    public function test_all_branches_attendance_and_salary_carry_the_employees_branch(): void
    {
        $this->allMode()->post('/attendance', ['date' => '2026-12-14', 'attendance' => [$this->nina->id => ['status' => 'absent']]])->assertSessionHasNoErrors();
        $att = Attendance::withoutGlobalScopes()->where('employee_id', $this->nina->id)->firstOrFail();
        $this->assertSame($this->north->id, $att->branch_id);

        $this->allMode()->post('/salary-payments', [
            'employee_id' => $this->nina->id, 'payment_date' => '2026-12-10', 'for_month' => '2026-12', 'amount' => '1000', 'mode' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->north->id, SalaryPayment::withoutGlobalScopes()->firstOrFail()->branch_id);
    }

    public function test_absences_marked_in_all_branches_mode_reach_the_payroll_calculation(): void
    {
        $this->allMode()->post('/attendance', ['date' => '2026-11-10', 'attendance' => [$this->nina->id => ['status' => 'absent']]]);
        $structure = $this->in($this->north, fn () => app(PayrollStructureService::class)->save($this->nina, ['effective_from' => '2026-01-01', 'basic_salary' => '30000.00', 'lines' => []]));

        $c = $this->in($this->north, fn () => app(PayrollCalculator::class)->calculate($this->nina, Carbon::parse('2026-11-01'), $structure->load('lines')));
        $this->assertSame(1, $c['absent_days']);
    }

    // --- D3 ------------------------------------------------------------------------------------------------------

    private function salaryData(array $over = []): array
    {
        return $over + ['employee_id' => $this->nina->id, 'payment_date' => '2026-12-10', 'for_month' => '2026-11', 'amount' => '500', 'mode' => 'cash'];
    }

    public function test_manual_salary_for_a_month_with_live_payroll_needs_confirmation(): void
    {
        $this->liveEntry();

        $this->allMode()->post('/salary-payments', $this->salaryData())->assertSessionHasErrors('confirm_existing');
        $this->assertSame(0, SalaryPayment::withoutGlobalScopes()->count());

        $this->allMode()->post('/salary-payments', $this->salaryData(['confirm_existing' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(1, SalaryPayment::withoutGlobalScopes()->count());
    }

    public function test_confirmation_checkbox_is_shown_after_the_warning(): void
    {
        $this->liveEntry();
        $this->allMode()->from('/salary-payments/create')->followingRedirects()->post('/salary-payments', $this->salaryData())
            ->assertSee('Tick the box to confirm')->assertSee('name="confirm_existing"', false);
    }

    public function test_no_warning_without_a_live_payroll_entry(): void
    {
        $this->allMode()->post('/salary-payments', $this->salaryData())->assertSessionHasNoErrors();
        $this->assertSame(1, SalaryPayment::withoutGlobalScopes()->count());
    }

    public function test_reversed_payroll_does_not_trigger_the_warning(): void
    {
        $this->liveEntry(PayrollStatus::Reversed);
        $this->allMode()->post('/salary-payments', $this->salaryData())->assertSessionHasNoErrors();
    }

    // --- D10 -----------------------------------------------------------------------------------------------------

    public function test_attendance_times_must_be_times(): void
    {
        $row = fn (array $t) => ['date' => '2026-12-14', 'attendance' => [$this->nina->id => ['status' => 'present'] + $t]];

        $this->allMode()->post('/attendance', $row(['check_in' => 'banana']))->assertSessionHasErrors('attendance.'.$this->nina->id.'.check_in');
        $this->allMode()->post('/attendance', $row(['check_out' => '25:99']))->assertSessionHasErrors('attendance.'.$this->nina->id.'.check_out');
        $this->allMode()->post('/attendance', $row(['check_in' => '09:30', 'check_out' => '6:15 PM']))->assertSessionHasNoErrors();
        $this->allMode()->post('/attendance', $row(['check_in' => '09:30:00']))->assertSessionHasNoErrors();
    }
}
