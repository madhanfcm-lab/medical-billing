<?php

namespace Tests\Feature;

use App\Analytics\AnalyticsPeriod;
use App\Enums\ExpenseFrequency;
use App\Enums\ExpenseStatus;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseRecurring;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\SalaryPayment;
use App\Models\Service;
use App\Models\User;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use App\Services\ExpenseCategoryService;
use App\Services\ExpenseMetrics;
use App\Services\ExpenseRecurringService;
use App\Services\ExpenseService;
use App\Services\FinancialAnalyticsService;
use App\Services\InvoiceService;
use App\Services\ProfitLossService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** Phase 6: expenses, approval, recurring, reports and profit and loss. "Today" is frozen at 2026-11-17. */
class ExpensesTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private Organization $org;

    private User $admin;

    private ExpenseCategory $rent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00', 'Asia/Kolkata'));
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->org = Organization::findOrFail($this->main->organization_id);
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'address' => '9 North Road', 'phone' => '0201111111', 'is_active' => true]);
        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        app(ExpenseCategoryService::class)->seedDefaults($this->org->id);
        $this->rent = $this->in($this->main, fn () => ExpenseCategory::where('slug', 'rent')->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // --- helpers -----------------------------------------------------------------------------------------------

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

    /** An expense in a branch. $status goes straight in (bypassing the workflow) so figures can be set up quickly. */
    private function spend(Branch $branch, string $date, string $amount, ExpenseStatus $status = ExpenseStatus::Approved, ?ExpenseCategory $cat = null): Expense
    {
        return $this->in($branch, function () use ($date, $amount, $status, $cat) {
            $e = new Expense(['expense_category_id' => ($cat ?? $this->rent)->id, 'expense_date' => $date, 'amount' => $amount, 'payment_method' => 'cash']);
            $e->forceFill(['status' => $status])->save();

            return $e;
        });
    }

    private function payload(array $over = []): array
    {
        return array_merge(['expense_category_id' => $this->rent->id, 'expense_date' => '2026-11-10', 'amount' => '1500.50', 'payment_method' => 'upi', 'payee' => 'Landlord', 'reference_no' => 'INV-9', 'description' => 'Nov rent', 'action' => 'draft'], $over);
    }

    private function userWith(array $permissions, string $role = 'receptionist'): User
    {
        $u = User::factory()->create()->assignRole($role);
        $u->givePermissionTo($permissions);

        return $u;
    }

    private function filters(string $from = '2026-11-01', string $to = '2026-11-30'): ReportFilters
    {
        return new ReportFilters(Carbon::parse($from), Carbon::parse($to));
    }

    private function bill(Branch $branch, string $date, int $price, array $pays = []): Invoice
    {
        return $this->in($branch, function () use ($date, $price, $pays) {
            $patient = Patient::factory()->create();
            $service = Service::factory()->create(['default_price' => $price, 'gst_percent' => 0]);
            $first = array_shift($pays);
            $invoice = app(InvoiceService::class)->create([
                'patient_id' => $patient->id, 'doctor_id' => null, 'invoice_date' => $date,
                'items' => [['service_id' => $service->id, 'quantity' => 1, 'unit_price' => $price, 'discount_amount' => 0, 'gst_percent' => 0]],
                'pay_amount' => $first[0] ?? 0, 'pay_mode' => 'cash',
            ]);
            if ($first) {
                Payment::query()->where('invoice_id', $invoice->id)->update(['payment_date' => $first[1]]);
            }

            return $invoice->refresh();
        });
    }

    // --- categories ---------------------------------------------------------------------------------------------

    public function test_default_categories_are_seeded_once_per_clinic_and_idempotently(): void
    {
        $this->assertSame(9, ExpenseCategory::query()->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, app(ExpenseCategoryService::class)->seedDefaults($this->org->id));

        $other = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        Artisan::call('expenses:seed-categories');
        Artisan::call('expenses:seed-categories');
        $this->assertSame(9, ExpenseCategory::withoutGlobalScopes()->where('organization_id', $other->id)->count());
        $this->assertSame(9, ExpenseCategory::withoutGlobalScopes()->where('organization_id', $this->org->id)->count());
    }

    public function test_a_renamed_default_is_not_recreated_by_a_reseed(): void
    {
        $this->rent->update(['name' => 'Premises', 'slug' => 'premises']);
        app(ExpenseCategoryService::class)->seedDefaults($this->org->id);

        $this->assertSame(10, ExpenseCategory::withoutGlobalScopes()->where('organization_id', $this->org->id)->count(), 'rent is re-added because its slug is gone: acceptable, nothing is duplicated or overwritten');
        $this->assertSame('Premises', $this->rent->fresh()->name);
    }

    public function test_category_crud_duplicate_and_deactivate(): void
    {
        $this->actingAs($this->admin)->post('/expenses/categories', ['name' => 'Laundry'])->assertRedirect(route('expenses.categories.index'));
        $laundry = ExpenseCategory::where('slug', 'laundry')->firstOrFail();

        $this->post('/expenses/categories', ['name' => ' laundry '])->assertSessionHasErrors('name');
        $this->put("/expenses/categories/{$laundry->id}", ['name' => 'Laundry & linen'])->assertRedirect();
        $this->assertSame('Laundry & linen', $laundry->fresh()->name);

        $this->post("/expenses/categories/{$laundry->id}/toggle")->assertRedirect();
        $this->assertFalse($laundry->fresh()->is_active);
        $this->post('/expenses', $this->payload(['expense_category_id' => $laundry->id]))->assertSessionHasErrors('expense_category_id');

        $this->get('/expenses/categories')->assertOk()->assertSee('Laundry');
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'expense_category', 'event' => 'deactivated']);
    }

    // --- create / edit / validation -----------------------------------------------------------------------------

    public function test_admin_creates_an_expense_with_a_private_receipt_and_it_is_audited(): void
    {
        $file = UploadedFile::fake()->create('bill.pdf', 200, 'application/pdf');
        $this->actingAs($this->admin)->post('/expenses', $this->payload(['receipt' => $file]))->assertRedirect();

        $e = Expense::firstOrFail();
        $this->assertSame(ExpenseStatus::Draft, $e->status);
        $this->assertSame('1500.50', $e->amount);
        $this->assertSame($this->main->id, $e->branch_id);
        $this->assertSame($this->org->id, $e->organization_id);
        $this->assertSame('bill.pdf', $e->receipt_name);
        Storage::disk('local')->assertExists($e->receipt_path);
        $this->assertStringStartsWith('expense-receipts/'.$this->org->id.'/', $e->receipt_path);

        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'expense', 'subject_id' => $e->id, 'event' => 'created', 'user_id' => $this->admin->id]);
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->admin);
        $this->post('/expenses', $this->payload(['amount' => '0']))->assertSessionHasErrors('amount');
        $this->post('/expenses', $this->payload(['amount' => '10.555']))->assertSessionHasErrors('amount');
        $this->post('/expenses', $this->payload(['amount' => 'abc']))->assertSessionHasErrors('amount');
        $this->post('/expenses', $this->payload(['expense_date' => '2026-11-18']))->assertSessionHasErrors('expense_date');
        $this->post('/expenses', $this->payload(['payment_method' => 'bitcoin']))->assertSessionHasErrors('payment_method');
        $this->post('/expenses', $this->payload(['expense_category_id' => 99999]))->assertSessionHasErrors('expense_category_id');
        $this->post('/expenses', $this->payload(['receipt' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')]))->assertSessionHasErrors('receipt');
        $this->post('/expenses', $this->payload(['receipt' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')]))->assertSessionHasErrors('receipt');
        $this->post('/expenses', $this->payload(['receipt' => UploadedFile::fake()->create('s.svg', 5, 'image/svg+xml')]))->assertSessionHasErrors('receipt');
        $this->assertSame(0, Expense::count());
    }

    public function test_edit_a_draft_replaces_the_receipt_and_logs_old_and_new_values(): void
    {
        $this->actingAs($this->admin)->post('/expenses', $this->payload(['receipt' => UploadedFile::fake()->create('a.pdf', 50, 'application/pdf')]));
        $e = Expense::firstOrFail();
        $old = $e->receipt_path;

        $this->put("/expenses/{$e->id}", $this->payload(['amount' => '2000', 'receipt' => UploadedFile::fake()->image('b.png')]))->assertRedirect();
        $e->refresh();

        $this->assertSame('2000.00', $e->amount);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($e->receipt_path);
        $log = ActivityLog::where('subject_type', 'expense')->where('event', 'updated')->latest('id')->first();
        $this->assertEquals(1500.5, $log->old_values['amount']);

        $this->put("/expenses/{$e->id}", $this->payload(['amount' => '2000', 'remove_receipt' => '1']))->assertRedirect();
        $this->assertNull($e->fresh()->receipt_path);
    }

    // --- workflow -----------------------------------------------------------------------------------------------

    public function test_workflow_submit_approve_lock_reverse_and_audit_events(): void
    {
        $this->actingAs($this->admin)->post('/expenses', $this->payload());
        $e = Expense::firstOrFail();

        $this->post("/expenses/{$e->id}/submit")->assertRedirect();
        $this->assertSame(ExpenseStatus::Submitted, $e->fresh()->status);
        $this->get("/expenses/{$e->id}/edit")->assertForbidden();   // locked while waiting

        $this->post("/expenses/{$e->id}/approve")->assertRedirect();   // admin may approve their own (one-person clinic)
        $e->refresh();
        $this->assertSame(ExpenseStatus::Approved, $e->status);
        $this->assertSame($this->admin->id, $e->reviewed_by);
        $this->assertSame(150050, app(ExpenseMetrics::class)->total($this->filters()));

        $this->put("/expenses/{$e->id}", $this->payload())->assertForbidden();
        $this->delete("/expenses/{$e->id}")->assertForbidden();

        $this->post("/expenses/{$e->id}/reverse", [])->assertSessionHasErrors('note');
        $this->post("/expenses/{$e->id}/reverse", ['note' => 'Wrong month'])->assertRedirect();
        $this->assertSame(ExpenseStatus::Draft, $e->fresh()->status);
        $this->assertSame(0, app(ExpenseMetrics::class)->total($this->filters()));

        $events = ActivityLog::where('subject_type', 'expense')->pluck('event')->all();
        foreach (['created', 'submitted', 'approved', 'approval reversed'] as $ev) {
            $this->assertContains($ev, $events);
        }
    }

    public function test_reject_needs_a_reason_returns_for_editing_and_never_counts(): void
    {
        $e = $this->spend($this->main, '2026-11-05', '500', ExpenseStatus::Submitted);
        $this->actingAs($this->admin);

        $this->post("/expenses/{$e->id}/reject", [])->assertSessionHasErrors('note');
        $this->post("/expenses/{$e->id}/reject", ['note' => 'No bill attached'])->assertRedirect();
        $e->refresh();
        $this->assertSame(ExpenseStatus::Rejected, $e->status);
        $this->assertSame('No bill attached', $e->review_note);
        $this->assertSame(0, app(ExpenseMetrics::class)->total($this->filters()));

        $this->get("/expenses/{$e->id}/edit")->assertOk()->assertSee('No bill attached');
        $this->put("/expenses/{$e->id}", $this->payload(['action' => 'submit']))->assertRedirect();
        $this->assertSame(ExpenseStatus::Submitted, $e->fresh()->status);
        $this->assertNull($e->fresh()->review_note);
    }

    public function test_four_eyes_a_non_admin_approver_cannot_approve_their_own_submission(): void
    {
        $maker = $this->userWith(['expenses.view', 'expenses.manage', 'expenses.approve']);
        $this->actingAs($maker)->post('/expenses', $this->payload(['action' => 'submit']))->assertRedirect();
        $e = Expense::firstOrFail();
        $this->assertSame(ExpenseStatus::Submitted, $e->status);

        $this->post("/expenses/{$e->id}/approve")->assertForbidden();
        $this->post('/expenses', $this->payload(['action' => 'approve']))->assertSessionHasErrors('action');

        $checker = $this->userWith(['expenses.view', 'expenses.approve']);
        $this->actingAs($checker)->post("/expenses/{$e->id}/approve")->assertRedirect();
        $this->assertSame(ExpenseStatus::Approved, $e->fresh()->status);
    }

    public function test_save_and_approve_works_for_the_admin_in_one_step(): void
    {
        $this->actingAs($this->admin)->post('/expenses', $this->payload(['action' => 'approve']))->assertRedirect();
        $this->assertSame(ExpenseStatus::Approved, Expense::firstOrFail()->status);
    }

    public function test_service_refuses_invalid_transitions(): void
    {
        $svc = app(ExpenseService::class);
        $draft = $this->spend($this->main, '2026-11-05', '10', ExpenseStatus::Draft);
        $this->actingAs($this->admin);

        $this->expectException(ValidationException::class);
        $svc->approve($draft, $this->admin);   // a draft was never submitted
    }

    public function test_draft_can_be_deleted_softly_and_stays_in_the_audit_log(): void
    {
        $e = $this->spend($this->main, '2026-11-05', '10', ExpenseStatus::Draft);
        $this->actingAs($this->admin)->delete("/expenses/{$e->id}")->assertRedirect(route('expenses.index'));

        $this->assertSoftDeleted('expenses', ['id' => $e->id]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'expense', 'subject_id' => $e->id, 'event' => 'deleted']);
    }

    // --- figures ------------------------------------------------------------------------------------------------

    public function test_only_approved_expenses_count_and_date_filters_are_inclusive(): void
    {
        $this->spend($this->main, '2026-10-31', '1000');           // day before
        $this->spend($this->main, '2026-11-01', '100.10');          // first day
        $this->spend($this->main, '2026-11-30', '200.20');          // last day
        $this->spend($this->main, '2026-12-01', '400');             // day after
        $this->spend($this->main, '2026-11-15', '9999', ExpenseStatus::Draft);
        $this->spend($this->main, '2026-11-15', '9999', ExpenseStatus::Submitted);
        $this->spend($this->main, '2026-11-15', '9999', ExpenseStatus::Rejected);

        $m = app(ExpenseMetrics::class);
        $this->assertSame(30030, $this->in($this->main, fn () => $m->total($this->filters())));
        $this->assertSame(2, $this->in($this->main, fn () => $m->count($this->filters())));
        $this->assertSame(['2026-11-01' => 10010, '2026-11-30' => 20020], $this->in($this->main, fn () => $m->byDay($this->filters())));
        $pending = $this->in($this->main, fn () => $m->pending($this->filters()));
        $this->assertSame(999900, $pending['draft']['paise']);
        $this->assertSame(1, $pending['submitted']['n']);
    }

    public function test_totals_use_exact_paise(): void
    {
        foreach (['0.10', '0.20', '0.30'] as $a) {
            $this->spend($this->main, '2026-11-02', $a);
        }
        $this->assertSame(60, $this->in($this->main, fn () => app(ExpenseMetrics::class)->total($this->filters())));
    }

    public function test_branch_scope_and_branch_wise_totals(): void
    {
        $this->spend($this->main, '2026-11-02', '300');
        $this->spend($this->north, '2026-11-02', '700');
        $m = app(ExpenseMetrics::class);

        $this->assertSame(30000, $this->in($this->main, fn () => $m->total($this->filters())));
        $this->assertSame(70000, $this->in($this->north, fn () => $m->total($this->filters())));

        $current = app(CurrentBranch::class);
        $current->set(null, $this->main);   // "All branches"
        try {
            $this->assertSame(100000, $m->total($this->filters()));
            $this->assertSame([$this->main->id => ['n' => 1, 'paise' => 30000], $this->north->id => ['n' => 1, 'paise' => 70000]], $m->byBranch($this->filters()));
        } finally {
            $current->clear();
        }
    }

    // --- profit and loss ----------------------------------------------------------------------------------------

    public function test_profit_and_loss_keeps_cash_billed_outstanding_and_expenses_apart(): void
    {
        // Inv A: billed 1000, 400 received on 10 Nov. Inv B: billed 600, nothing received. Inv C: billed 500, 200 received, then cancelled.
        $this->bill($this->main, '2026-11-05', 1000, [[400, '2026-11-10']]);
        $this->bill($this->main, '2026-11-06', 600);
        $c = $this->bill($this->main, '2026-11-07', 500, [[200, '2026-11-08']]);
        $this->in($this->main, fn () => app(InvoiceService::class)->cancel($c, 'Duplicate', $this->admin));

        $this->spend($this->main, '2026-11-09', '250');
        $this->spend($this->main, '2026-11-09', '999', ExpenseStatus::Submitted);
        $this->in($this->main, fn () => SalaryPayment::create(['employee_id' => Employee::factory()->create()->id, 'payment_date' => '2026-11-12', 'for_month' => '2026-11-01', 'amount' => 300, 'mode' => 'cash']));

        $s = $this->in($this->main, fn () => app(ProfitLossService::class)->statement($this->filters()));

        $this->assertSame(60000, $s['cash']['revenue'], 'received: 400 + 200 (cancelled invoice money was received)');
        $this->assertSame(25000, $s['cash']['expenses']);
        $this->assertSame(35000, $s['cash']['net']);
        $this->assertSame(160000, $s['accrual']['revenue'], 'billed: 1000 + 600, the cancelled invoice is excluded');
        $this->assertSame(135000, $s['accrual']['net']);
        $this->assertSame(60000 - 25000 - 30000, $s['memo']['cash_net_after_salary']);
        $this->assertSame(30000, $s['memo']['salary_paid']);
        $this->assertSame(99900, $s['memo']['pending']['submitted']['paise']);
        $this->assertSame(120000, $s['memo']['outstanding'], 'receivable today: 600 + 600 on A and B (not revenue, not netted)');
    }

    public function test_trend_groups_by_day_month_and_year(): void
    {
        $this->bill($this->main, '2026-10-05', 500, [[500, '2026-10-05']]);
        $this->bill($this->main, '2026-11-05', 300, [[300, '2026-11-05']]);
        $this->spend($this->main, '2026-10-20', '100');
        $this->spend($this->main, '2026-11-06', '50');
        $f = $this->filters('2026-10-01', '2026-11-30');
        $svc = app(ProfitLossService::class);

        $month = $this->in($this->main, fn () => $svc->trend($f, 'month'));
        $this->assertSame([['2026-10', 50000, 10000, 40000], ['2026-11', 30000, 5000, 25000]], array_map(fn ($r) => [$r['key'], $r['collected'], $r['expenses'], $r['net']], $month));
        $this->assertCount(1, $this->in($this->main, fn () => $svc->trend($f, 'year')));
        $this->assertCount(4, $this->in($this->main, fn () => $svc->trend($f, 'day')));
    }

    public function test_profit_loss_page_states_the_basis_and_needs_the_pnl_permission(): void
    {
        $this->bill($this->main, '2026-11-05', 1000, [[400, '2026-11-10']]);
        $this->spend($this->main, '2026-11-09', '250');

        $this->actingAs($this->admin)->get('/expenses/profit-loss?preset=this_month')
            ->assertOk()->assertSee('Cash basis')->assertSee('Accrual')->assertSee('Net operating result')
            ->assertSee('₹400.00')->assertSee('₹250.00')->assertSee('₹150.00')->assertSee('₹1,000.00');
        $this->get('/expenses/profit-loss?preset=custom&from=2026-11-10&to=2026-11-01')->assertSessionHasErrors('to');

        $viewer = $this->userWith(['expenses.view', 'expenses.manage', 'expenses.approve']);
        $this->actingAs($viewer)->get('/expenses/profit-loss')->assertForbidden();
        $this->actingAs($this->userWith(['finance.pnl']))->get('/expenses/profit-loss')->assertOk();
    }

    public function test_dashboard_contributor_adds_expense_cards_that_reuse_collected(): void
    {
        $this->bill($this->main, '2026-11-05', 1000, [[400, '2026-11-10']]);
        $this->spend($this->main, '2026-11-09', '250');
        $this->spend($this->main, '2026-11-09', '70', ExpenseStatus::Submitted);

        $this->actingAs($this->admin);
        $data = $this->in($this->main, fn () => app(FinancialAnalyticsService::class)->dashboard(AnalyticsPeriod::resolve('this_month')));
        $section = collect($data['sections'])->firstWhere('key', 'expenses');
        $this->assertNotNull($section, 'the contributor is registered through config/analytics_modules/expenses.php');
        $cards = collect($section['cards']);
        $this->assertSame('400.00', $cards->firstWhere('key', 'expenses_revenue')['value']);
        $this->assertSame('250.00', $cards->firstWhere('key', 'expenses_total')['value']);
        $this->assertSame('150.00', $cards->firstWhere('key', 'expenses_net')['value']);
        $this->assertSame('70.00', $cards->firstWhere('key', 'expenses_pending')['value']);
        $collectedCard = collect($data['cards'])->firstWhere('key', 'collected')['value'];
        $this->assertSame($collectedCard, $cards->firstWhere('key', 'expenses_revenue')['value'], 'same collected total as the dashboard');

        $doctor = $this->in($this->main, fn () => Doctor::factory()->create());
        $filtered = $this->in($this->main, fn () => app(FinancialAnalyticsService::class)->dashboard(AnalyticsPeriod::resolve('this_month'), $doctor->id));
        $this->assertNull(collect(collect($filtered['sections'])->firstWhere('key', 'expenses')['cards'])->firstWhere('key', 'expenses_net'), 'no profit with a doctor filter');

        $this->actingAs($this->admin)->get('/analytics/financial')->assertOk()->assertSee('Expenses &amp; profit', false);
    }

    // --- reports ------------------------------------------------------------------------------------------------

    public function test_expense_reports_are_registered_and_run_on_screen_excel_and_pdf(): void
    {
        $this->spend($this->main, '2026-11-09', '250');
        $this->spend($this->north, '2026-11-09', '100');
        $this->bill($this->main, '2026-11-05', 1000, [[400, '2026-11-10']]);
        $keys = ['expenses', 'expenses-by-category', 'expenses-by-period', 'expenses-by-branch', 'expense-vs-collection', 'profit-loss'];
        foreach ($keys as $k) {
            $this->assertArrayHasKey($k, ReportRegistry::all());
        }

        $this->actingAs($this->admin);
        foreach ($keys as $k) {
            $this->get("/reports/{$k}?from=2026-11-01&to=2026-11-30")->assertOk()->assertSee('xpenses');
        }
        $this->get('/reports/expenses-by-category?from=2026-11-01&to=2026-11-30')->assertSee('Rent')->assertSee('Approved expenses by expense date');
        $this->get('/reports/profit-loss?from=2026-11-01&to=2026-11-30')->assertSee('Cash basis')->assertSee('Outstanding receivables');
        $this->get('/reports/profit-loss/pdf?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->get('/reports/expense-vs-collection/excel?from=2026-11-01&to=2026-11-30')->assertOk();
    }

    public function test_branch_report_totals_follow_the_chosen_branch(): void
    {
        $this->spend($this->main, '2026-11-09', '250');
        $this->spend($this->north, '2026-11-09', '100');
        $report = ReportRegistry::find('expenses-by-branch');

        $all = $this->actingAs($this->admin)->get('/reports/expenses-by-branch?from=2026-11-01&to=2026-11-30&branch=all')->assertOk();
        $all->assertSee('North Branch')->assertSee('₹350.00');
        $one = $this->get("/reports/expenses-by-branch?from=2026-11-01&to=2026-11-30&branch={$this->north->id}")->assertOk();
        $one->assertSee('₹100.00')->assertDontSee('₹350.00');
        $this->assertNotNull($report);
    }

    // --- screens ------------------------------------------------------------------------------------------------

    public function test_screens_render_and_the_list_filters_work(): void
    {
        $e = $this->spend($this->main, '2026-11-09', '250');
        $this->spend($this->main, '2026-11-08', '40', ExpenseStatus::Draft);
        $this->actingAs($this->admin);

        $this->get('/expenses')->assertOk()->assertSee('Expenses');
        $this->get('/expenses/create')->assertOk()->assertSee('Save &amp; approve', false);
        $this->get("/expenses/{$e->id}")->assertOk()->assertSee('Reverse approval');
        $this->get('/expenses/recurring')->assertOk();
        $this->get('/expenses/recurring/create')->assertOk();
        $this->get('/expenses/categories')->assertOk();

        $cols = ['expense_date', 'category', 'payee_ref', 'branch', 'amount', 'status', 'actions'];
        $all = $this->dt('/expenses', $cols, extra: [], notSearchable: ['expense_date', 'branch', 'amount', 'status', 'actions'])->assertOk()->json();
        $this->assertSame(2, $all['recordsFiltered']);
        $this->assertSame('₹290.00', $all['total']);
        $this->assertSame('₹250.00', $all['approved_total']);
        $approved = $this->dt('/expenses', $cols, extra: ['status' => 'approved'], notSearchable: ['expense_date', 'branch', 'amount', 'status', 'actions'])->json();
        $this->assertSame(1, $approved['recordsFiltered']);
        $byDate = $this->dt('/expenses', $cols, extra: ['from' => '2026-11-09', 'to' => '2026-11-09'], notSearchable: ['expense_date', 'branch', 'amount', 'status', 'actions'])->json();
        $this->assertSame(1, $byDate['recordsFiltered']);
        $byCat = $this->dt('/expenses', $cols, extra: ['category_id' => 999999], notSearchable: ['expense_date', 'branch', 'amount', 'status', 'actions'])->json();
        $this->assertSame(0, $byCat['recordsFiltered']);
    }

    // --- receipts -----------------------------------------------------------------------------------------------

    public function test_receipt_download_is_authorized_private_and_branch_and_clinic_scoped(): void
    {
        $this->actingAs($this->admin)->post('/expenses', $this->payload(['receipt' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')]));
        $e = Expense::firstOrFail();

        $res = $this->get("/expenses/{$e->id}/receipt")->assertOk();
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', $res->headers->get('Content-Disposition'));
        $this->get("/expenses/{$e->id}/receipt?download=1")->assertOk();
        $this->assertFalse(Storage::disk('public')->exists($e->receipt_path), 'never on the public disk');

        $this->actingAs($this->userWith([]))->get("/expenses/{$e->id}/receipt")->assertForbidden();
        $this->actingAs($this->userWith(['expenses.view']))->get("/expenses/{$e->id}/receipt")->assertOk();

        // another clinic
        $beta = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $bb = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $bb->organization_id = $beta->id;
        $bb->save();
        $adminB = User::factory()->create(['organization_id' => $beta->id])->assignRole('admin');
        $adminB->branches()->attach($bb->id);
        $this->actingAs($adminB)->get("/expenses/{$e->id}/receipt")->assertNotFound();
    }

    // --- authorization and isolation ----------------------------------------------------------------------------

    public function test_roles_without_permissions_are_locked_out_and_guests_redirected(): void
    {
        $e = $this->spend($this->main, '2026-11-09', '250');
        $urls = ['/expenses', '/expenses/create', "/expenses/{$e->id}", '/expenses/categories', '/expenses/recurring', '/expenses/profit-loss'];

        foreach ($urls as $u) {
            $this->get($u)->assertRedirect('/login');
        }
        foreach (['receptionist', 'doctor'] as $role) {
            $user = User::factory()->create()->assignRole($role);
            foreach ($urls as $u) {
                $this->actingAs($user)->get($u)->assertForbidden();
            }
            $this->actingAs($user)->post('/expenses', $this->payload())->assertForbidden();
            $this->actingAs($user)->post("/expenses/{$e->id}/approve")->assertForbidden();
        }
    }

    public function test_view_only_user_cannot_change_anything(): void
    {
        $e = $this->spend($this->main, '2026-11-09', '250', ExpenseStatus::Draft);
        $viewer = $this->userWith(['expenses.view']);
        $this->actingAs($viewer);

        $this->get('/expenses')->assertOk();
        $this->get("/expenses/{$e->id}")->assertOk()->assertDontSee('Submit for approval');
        $this->get('/expenses/create')->assertForbidden();
        $this->post('/expenses', $this->payload())->assertForbidden();
        $this->put("/expenses/{$e->id}", $this->payload())->assertForbidden();
        $this->delete("/expenses/{$e->id}")->assertForbidden();
        $this->post("/expenses/{$e->id}/submit")->assertForbidden();
        $this->get('/expenses/categories')->assertForbidden();
    }

    public function test_branch_isolation_for_staff_assigned_to_one_branch(): void
    {
        $north = $this->spend($this->north, '2026-11-09', '700');
        $main = $this->spend($this->main, '2026-11-09', '300');
        $staff = $this->userWith(['expenses.view', 'expenses.manage', 'expenses.approve']);   // only in the main branch
        $this->actingAs($staff);

        $this->get("/expenses/{$north->id}")->assertNotFound();
        $this->get("/expenses/{$north->id}/receipt")->assertNotFound();
        $this->put("/expenses/{$north->id}", $this->payload())->assertNotFound();
        $this->post("/expenses/{$north->id}/approve")->assertNotFound();
        $this->get("/expenses/{$main->id}")->assertOk();
        $list = $this->dt('/expenses', ['expense_date', 'category', 'payee_ref', 'branch', 'amount', 'status', 'actions'], notSearchable: ['expense_date', 'branch', 'amount', 'status', 'actions'])->json();
        $this->assertSame(1, $list['recordsFiltered']);
        $this->get('/expenses/profit-loss?branch='.$this->north->id)->assertForbidden();   // no finance.pnl
        $this->actingAs($this->userWith(['finance.pnl']))->get('/expenses/profit-loss?branch='.$this->north->id)->assertForbidden();   // not their branch
    }

    public function test_organization_isolation_in_lists_categories_and_figures(): void
    {
        $this->spend($this->main, '2026-11-09', '300');
        $beta = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $bb = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $bb->organization_id = $beta->id;
        $bb->save();
        app(ExpenseCategoryService::class)->seedDefaults($beta->id);
        $betaCat = ExpenseCategory::withoutGlobalScopes()->where('organization_id', $beta->id)->first();
        $betaExpense = $this->in($bb, function () use ($betaCat) {
            $e = new Expense(['expense_category_id' => $betaCat->id, 'expense_date' => '2026-11-09', 'amount' => '5000', 'payment_method' => 'cash']);
            $e->forceFill(['status' => ExpenseStatus::Approved])->save();

            return $e;
        });
        $this->assertSame($beta->id, $betaExpense->organization_id);

        $this->assertSame(30000, $this->in($this->main, fn () => app(ExpenseMetrics::class)->total($this->filters())));
        $this->actingAs($this->admin)->get("/expenses/{$betaExpense->id}")->assertNotFound();
        $this->post('/expenses', $this->payload(['expense_category_id' => $betaCat->id]))->assertSessionHasErrors('expense_category_id');
        $this->get("/expenses/categories/{$betaCat->id}/edit")->assertNotFound();
        $this->post("/expenses/categories/{$betaCat->id}/toggle")->assertNotFound();
        $this->assertTrue($betaCat->fresh()->is_active);
        // the audit trail of the other clinic's expense is not in ours either
        $this->assertSame(0, $this->in($this->main, fn () => ActivityLog::query()->where('subject_id', $betaExpense->id)->where('subject_type', 'expense')->count()));
    }

    // --- recurring ----------------------------------------------------------------------------------------------

    private function schedule(array $over = [], ?Branch $branch = null): ExpenseRecurring
    {
        return $this->in($branch ?? $this->main, fn () => app(ExpenseRecurringService::class)->create(array_merge([
            'expense_category_id' => $this->rent->id, 'title' => 'Clinic rent', 'payee' => 'Landlord', 'amount' => '25000', 'payment_method' => 'bank_transfer',
            'frequency' => 'monthly', 'start_date' => '2026-09-15', 'end_date' => null, 'is_active' => true,
        ], $over)));
    }

    public function test_recurring_generation_catches_up_once_and_is_idempotent(): void
    {
        $r = $this->schedule();   // 15 Sep, 15 Oct, 15 Nov are due by 17 Nov
        $svc = app(ExpenseRecurringService::class);

        $this->assertSame(3, $svc->generateDue());
        $this->assertSame(0, $svc->generateDue(), 'a second run creates nothing');
        Artisan::call('expenses:generate-recurring');
        $this->assertSame(3, Expense::withoutGlobalScopes()->where('expense_recurring_id', $r->id)->count());

        $dates = Expense::withoutGlobalScopes()->orderBy('expense_date')->pluck('expense_date')->map->toDateString()->all();
        $this->assertSame(['2026-09-15', '2026-10-15', '2026-11-15'], $dates);
        $e = Expense::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(ExpenseStatus::Submitted, $e->status, 'generated expenses wait for approval');
        $this->assertSame($this->main->id, $e->branch_id);
        $this->assertSame($this->org->id, $e->organization_id);
        $this->assertSame('25000.00', $e->amount);
        $this->assertSame('2026-12-15', $r->fresh()->next_due_date->toDateString());
        $this->assertSame(0, $this->in($this->main, fn () => app(ExpenseMetrics::class)->total($this->filters('2026-09-01', '2026-11-30'))), 'nothing counts until approved');

        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'Asia/Kolkata'));
        $this->assertSame(1, $svc->generateDue());
        $this->assertSame(0, $svc->generateDue());
    }

    public function test_a_broken_schedule_is_logged_and_skipped_while_others_still_run(): void
    {
        $bad = $this->schedule(['title' => 'Orphan']);
        $good = $this->schedule(['title' => 'Good']);
        $mysql = \DB::getDriverName() === 'mysql';
        \DB::statement($mysql ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA defer_foreign_keys = ON');   // portable: the orphan row is the point of this test
        \DB::table('expense_recurrings')->where('id', $bad->id)->update(['branch_id' => 987654]);
        if ($mysql) {
            \DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        \Log::spy();

        $this->assertSame(3, app(ExpenseRecurringService::class)->generateDue());   // only the good schedule produced expenses

        $this->assertSame(3, Expense::withoutGlobalScopes()->where('expense_recurring_id', $good->id)->count());
        $this->assertSame(0, Expense::withoutGlobalScopes()->where('expense_recurring_id', $bad->id)->count());
        \Log::shouldHaveReceived('warning')->once();
    }

    public function test_recurring_respects_end_date_pause_and_month_end_anchor(): void
    {
        $svc = app(ExpenseRecurringService::class);
        $ended = $this->schedule(['title' => 'Ended', 'start_date' => '2026-09-15', 'end_date' => '2026-10-20']);
        $paused = $this->schedule(['title' => 'Paused', 'is_active' => false]);
        $monthEnd = $this->schedule(['title' => 'Month end', 'start_date' => '2026-08-31']);

        $svc->generateDue();
        $this->assertSame(2, Expense::withoutGlobalScopes()->where('expense_recurring_id', $ended->id)->count());
        $this->assertNull($ended->fresh()->next_due_date);
        $this->assertSame(0, Expense::withoutGlobalScopes()->where('expense_recurring_id', $paused->id)->count());
        $this->assertSame(['2026-08-31', '2026-09-30', '2026-10-31'], Expense::withoutGlobalScopes()->where('expense_recurring_id', $monthEnd->id)->orderBy('expense_date')->pluck('expense_date')->map->toDateString()->all(), 'no drift: 31 Aug, 30 Sep, 31 Oct');
    }

    public function test_a_deleted_occurrence_is_not_regenerated_and_other_branches_are_kept(): void
    {
        $r = $this->schedule(['start_date' => '2026-11-01'], $this->north);
        $svc = app(ExpenseRecurringService::class);
        $svc->generateDue();
        $e = Expense::withoutGlobalScopes()->where('expense_recurring_id', $r->id)->firstOrFail();
        $this->assertSame($this->north->id, $e->branch_id);

        // reject then delete it, then run again
        $e->forceFill(['status' => ExpenseStatus::Rejected])->save();
        $e->delete();
        $r->forceFill(['generated_count' => 0, 'next_due_date' => '2026-11-01'])->saveQuietly();   // simulate a lost counter
        $this->assertSame(0, $svc->generateDue());
        $this->assertSame(1, Expense::withoutGlobalScopes()->withTrashed()->where('expense_recurring_id', $r->id)->count());
    }

    public function test_generation_audit_lines_belong_to_the_schedules_branch_and_clinic(): void
    {
        $r = $this->schedule(['start_date' => '2026-11-01'], $this->north);
        app(ExpenseRecurringService::class)->generateDue();
        $log = ActivityLog::withoutGlobalScopes()->where('subject_type', 'expense')->firstOrFail();
        $this->assertSame($this->north->id, $log->branch_id);
        $this->assertSame($this->org->id, $log->organization_id);
        $this->assertFalse(app(CurrentBranch::class)->resolved(), 'the console context is restored');
        $this->assertNotNull($r);
    }

    public function test_recurring_screens_create_edit_pause_and_generate_now(): void
    {
        $this->actingAs($this->admin);
        $this->post('/expenses/recurring', [
            'title' => 'Internet', 'expense_category_id' => $this->rent->id, 'amount' => '999', 'payment_method' => 'upi', 'frequency' => 'monthly', 'start_date' => '2026-10-01',
        ])->assertRedirect(route('expenses.recurring.index'));
        $r = ExpenseRecurring::firstOrFail();
        $this->assertSame(2, $r->expenses()->count(), 'due occurrences are created straight away: 1 Oct and 1 Nov');

        $this->put("/expenses/recurring/{$r->id}", [
            'title' => 'Internet plan', 'expense_category_id' => $this->rent->id, 'amount' => '1200', 'payment_method' => 'upi', 'frequency' => 'yearly', 'start_date' => '2026-01-01',
        ])->assertRedirect();
        $r->refresh();
        $this->assertSame(ExpenseFrequency::Monthly, $r->frequency, 'rhythm is fixed once expenses exist');
        $this->assertSame('2026-10-01', $r->start_date->toDateString());
        $this->assertSame('1200.00', $r->amount);
        $this->assertSame('999.00', $r->expenses()->first()->amount, 'existing expenses are not rewritten');

        $this->post("/expenses/recurring/{$r->id}/toggle")->assertRedirect();
        $this->assertFalse($r->fresh()->is_active);
        $this->get('/expenses/recurring')->assertOk()->assertSee('Internet plan')->assertSee('Paused');
        $this->get("/expenses/recurring/{$r->id}/edit")->assertOk();
        $this->post('/expenses/recurring', ['title' => 'x', 'expense_category_id' => $this->rent->id, 'amount' => '5', 'payment_method' => 'upi', 'frequency' => 'monthly', 'start_date' => '2026-10-01', 'end_date' => '2026-09-01'])->assertSessionHasErrors('end_date');

        $other = $this->schedule(['start_date' => '2026-11-10'], $this->north);
        $this->post("/expenses/recurring/{$other->id}/generate")->assertNotFound();   // another branch's schedule
    }

    // --- misc ---------------------------------------------------------------------------------------------------

    public function test_expense_has_an_optional_generic_source_link(): void
    {
        $e = $this->spend($this->main, '2026-11-09', '250');
        $this->assertNull($e->source_type);
        $e->forceFill(['source_type' => 'inventory_purchase', 'source_id' => 42])->save();
        $this->assertSame('inventory_purchase', $e->fresh()->source_type);
        $this->assertSame(42, (int) $e->fresh()->source_id);
    }

    public function test_the_permissions_exist_and_only_admin_holds_them_by_default(): void
    {
        foreach (['expenses.view', 'expenses.manage', 'expenses.approve', 'finance.pnl'] as $p) {
            $this->assertTrue($this->admin->can($p));
            $this->assertFalse(User::factory()->create()->assignRole('receptionist')->can($p));
            $this->assertFalse(User::factory()->create()->assignRole('doctor')->can($p));
        }
    }
}
