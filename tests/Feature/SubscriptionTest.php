<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\Patient;
use App\Models\PlatformActivity;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** What customers pay you, what happens when they stop, and what you can see about them. */
class SubscriptionTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private Organization $clinic;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->clinic = Organization::create(['name' => 'Payer Clinic', 'max_branches' => 2, 'is_active' => true, 'price_per_branch' => 1000]);
        $branch = new Branch(['name' => 'Payer Main', 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $this->clinic->id;
        $branch->save();
        $this->admin = User::factory()->create(['organization_id' => $this->clinic->id])->assignRole('admin');
        $this->admin->branches()->attach($branch->id);

        $this->owner = new User(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'secret123', 'is_active' => true]);
        $this->owner->is_super_admin = true;
        $this->owner->save();
    }

    private function state(array $set): string
    {
        $this->clinic->forceFill(array_merge(['paid_until' => null, 'trial_ends_at' => null, 'grace_days' => 7, 'is_active' => true], $set))->save();

        return $this->clinic->fresh()->subscriptionState();
    }

    // ═══ where a customer stands ═══

    public function test_subscription_states(): void
    {
        $this->assertSame('unlimited', $this->state([]));                                                    // never charged: nothing enforced
        $this->assertSame('trial', $this->state(['trial_ends_at' => today()->addDays(3)]));
        $this->assertSame('trial', $this->state(['trial_ends_at' => today()]));                              // the last day still counts
        $this->assertSame('active', $this->state(['paid_until' => today()->addMonth()]));
        $this->assertSame('active', $this->state(['paid_until' => today()->addMonth(), 'trial_ends_at' => today()->subMonths(3)]));
        $this->assertSame('grace', $this->state(['paid_until' => today()->subDay()]));
        $this->assertSame('grace', $this->state(['paid_until' => today()->subDays(7)]));                     // exactly the grace days
        $this->assertSame('readonly', $this->state(['paid_until' => today()->subDays(8)]));
        $this->assertSame('grace', $this->state(['paid_until' => today()->subDays(10), 'grace_days' => 14]));
        $this->assertSame('readonly', $this->state(['trial_ends_at' => today()->subDays(30)]));              // a trial that was never paid for
        $this->assertSame('suspended', $this->state(['paid_until' => today()->addMonth(), 'is_active' => false]));
    }

    public function test_price_and_monthly_amount(): void
    {
        $this->assertSame('2000.00', $this->clinic->monthlyAmount());
        $this->clinic->update(['price_per_branch' => null]);
        config(['clinic.price_per_branch' => 750]);
        $this->assertSame('1500.00', $this->clinic->fresh()->monthlyAmount());
    }

    // ═══ recording payments ═══

    private function pay(array $over = [])
    {
        return $this->actingAs($this->owner)->post("/platform/organizations/{$this->clinic->id}/payments", array_merge([
            'amount' => '2000', 'paid_on' => today()->toDateString(), 'mode' => 'upi', 'months' => 1, 'reference' => 'UPI123',
        ], $over));
    }

    public function test_a_payment_extends_the_cover_and_is_remembered(): void
    {
        $this->pay()->assertSessionHasNoErrors()->assertRedirect(route('platform.organizations.edit', $this->clinic));

        $this->clinic->refresh();
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $this->clinic->paid_until->toDateString());
        $payment = OrganizationPayment::firstOrFail();
        $this->assertSame('2000.00', $payment->amount);
        $this->assertSame(1, $payment->months);
        $this->assertSame($this->owner->id, $payment->recorded_by);
        $this->assertNull($payment->previous_paid_until);
        $this->assertDatabaseHas('platform_activity', ['event' => 'payment', 'organization_id' => $this->clinic->id, 'user_id' => $this->owner->id]);
    }

    public function test_paying_early_extends_from_the_end_of_the_cover_and_a_lapsed_customer_restarts_today(): void
    {
        $this->clinic->update(['paid_until' => today()->addDays(10)]);
        $this->pay(['months' => 2]);
        $this->assertSame(today()->addDays(10)->addMonthsNoOverflow(2)->toDateString(), $this->clinic->fresh()->paid_until->toDateString());   // nothing lost

        $this->clinic->update(['paid_until' => today()->subMonths(2)]);
        $this->pay(['months' => 3]);
        $this->assertSame(today()->addMonthsNoOverflow(3)->toDateString(), $this->clinic->fresh()->paid_until->toDateString());                // no free back-dated months
    }

    public function test_a_payment_ends_the_trial_into_a_paid_period(): void
    {
        $this->clinic->update(['trial_ends_at' => today()->addDays(5)]);
        $this->pay();
        $this->assertSame(today()->addDays(5)->addMonthNoOverflow()->toDateString(), $this->clinic->fresh()->paid_until->toDateString());   // the rest of the trial is kept
        $this->assertSame('active', $this->clinic->fresh()->subscriptionState());
    }

    public function test_payment_rules(): void
    {
        $this->pay(['amount' => ''])->assertSessionHasErrors('amount');
        $this->pay(['months' => 0])->assertSessionHasErrors('months');
        $this->pay(['months' => 99])->assertSessionHasErrors('months');
        $this->pay(['mode' => 'barter'])->assertSessionHasErrors('mode');
        $this->pay(['paid_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('paid_on');
        $this->assertSame(0, OrganizationPayment::count());
    }

    public function test_only_the_latest_payment_can_be_undone(): void
    {
        $this->pay();
        $first = OrganizationPayment::firstOrFail();
        $afterFirst = $this->clinic->fresh()->paid_until->toDateString();
        $this->pay(['months' => 2]);
        $second = OrganizationPayment::latest('id')->firstOrFail();

        $this->delete("/platform/organization-payments/{$first->id}")->assertSessionHasErrors('payment');
        $this->assertSame(2, OrganizationPayment::count());

        $this->delete("/platform/organization-payments/{$second->id}")->assertSessionHasNoErrors();
        $this->assertSame($afterFirst, $this->clinic->fresh()->paid_until->toDateString());
        $this->assertSame(1, OrganizationPayment::count());
        $this->assertDatabaseHas('platform_activity', ['event' => 'payment_undone']);
    }

    public function test_clinic_staff_cannot_record_or_undo_payments(): void
    {
        $this->actingAs($this->admin)->post("/platform/organizations/{$this->clinic->id}/payments", ['amount' => 1, 'paid_on' => today()->toDateString(), 'mode' => 'cash', 'months' => 1])->assertForbidden();
        $this->pay();
        $this->actingAs($this->admin)->delete('/platform/organization-payments/'.OrganizationPayment::value('id'))->assertForbidden();
        $this->actingAs($this->admin)->get('/platform/payments')->assertForbidden();
        $this->actingAs($this->admin)->get('/platform/activity')->assertForbidden();
    }

    // ═══ what the clinic experiences ═══

    public function test_a_paid_up_or_trial_clinic_works_normally(): void
    {
        $this->clinic->update(['paid_until' => today()->addMonth()]);
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertDontSee('Read-only')->assertDontSee('Subscription due');
        $this->post('/patients', ['name' => 'New Person', 'gender' => 'male', 'phone' => '9811100011'])->assertSessionHasNoErrors();
        $this->assertSame(1, Patient::withoutGlobalScopes()->where('organization_id', $this->clinic->id)->count());
    }

    public function test_a_trial_that_is_about_to_end_is_flagged_to_the_admin(): void
    {
        $this->clinic->update(['trial_ends_at' => today()->addDays(2)]);
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('Your free trial ends in 2 days');

        $this->clinic->update(['trial_ends_at' => today()->addDays(20)]);
        $this->actingAs($this->admin)->get('/dashboard')->assertDontSee('free trial ends');
    }

    public function test_in_the_grace_period_it_still_works_with_a_reminder(): void
    {
        config(['clinic.support_contact' => 'help@platform.test']);
        $this->clinic->update(['paid_until' => today()->subDays(3)]);

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('Subscription due')->assertSee('help@platform.test');
        $this->post('/patients', ['name' => 'Still Works', 'gender' => 'male', 'phone' => '9811100012'])->assertSessionHasNoErrors();
    }

    public function test_when_it_lapses_for_good_the_clinic_becomes_read_only(): void
    {
        $this->clinic->update(['paid_until' => today()->subDays(20)]);
        $this->actingAs($this->admin);

        $this->get('/dashboard')->assertOk()->assertSee('Read-only');                                                // can look
        $this->get('/patients')->assertOk();
        $this->getJson('/patients', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->post('/patients', ['name' => 'Blocked', 'gender' => 'male', 'phone' => '9811100013'])->assertSessionHas('error');   // cannot add
        $this->assertSame(0, Patient::withoutGlobalScopes()->where('organization_id', $this->clinic->id)->count());
        $this->postJson('/patients', ['name' => 'Blocked'])->assertStatus(402);
        $this->post('/branch/switch', ['branch' => 'all'])->assertSessionMissing('error');                          // switching branch is only looking
    }

    public function test_paying_restores_a_read_only_clinic_at_once(): void
    {
        $this->clinic->update(['paid_until' => today()->subDays(40)]);
        $this->actingAs($this->admin)->post('/patients', ['name' => 'Blocked', 'gender' => 'male', 'phone' => '9811100014'])->assertSessionHas('error');

        $this->pay(['months' => 1]);
        $this->actingAs($this->admin)->post('/patients', ['name' => 'Back', 'gender' => 'male', 'phone' => '9811100014'])->assertSessionHasNoErrors();
        $this->assertSame(1, Patient::withoutGlobalScopes()->where('organization_id', $this->clinic->id)->count());
    }

    public function test_a_clinic_with_no_charging_history_is_never_restricted(): void
    {
        $this->clinic->update(['paid_until' => null, 'trial_ends_at' => null]);
        $this->actingAs($this->admin)->post('/patients', ['name' => 'Free', 'gender' => 'male', 'phone' => '9811100015'])->assertSessionHasNoErrors();
    }

    // ═══ what you see ═══

    public function test_the_customer_list_shows_status_usage_and_the_money(): void
    {
        $this->clinic->update(['paid_until' => today()->subDays(2)]);
        $this->actingAs($this->admin)->get('/dashboard');                                                       // a sign-in is recorded on login, not on a visit
        $this->post('/logout');
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password']);
        $this->assertNotNull($this->admin->fresh()->last_login_at);
        $this->post('/logout');

        $this->actingAs($this->owner)->get('/platform/organizations')->assertOk()->assertSee('Monthly revenue')->assertSee('Overdue');
        $row = $this->dt('/platform/organizations', ['name', 'branches', 'plan', 'usage', 'last_seen', 'actions'], '', [], ['branches', 'plan', 'usage', 'last_seen', 'actions'])
            ->assertJsonPath('recordsTotal', 2)->json('data');
        $row = collect($row)->first(fn ($r) => str_contains($r['name'], 'Payer Clinic'));   // the other row is the original, never-charged clinic

        $this->assertStringContainsString('Overdue', $row['plan']);
        $this->assertStringContainsString('2 d ago', $row['plan']);
        $this->assertStringContainsString('₹2,000.00 / month', $row['branches']);
        $this->assertStringContainsString('0 patients', $row['usage']);
        $this->assertStringNotContainsString('Never', $row['last_seen']);
    }

    public function test_the_list_filters(): void
    {
        $trial = Organization::create(['name' => 'On Trial', 'max_branches' => 1, 'is_active' => true, 'trial_ends_at' => today()->addDays(4)]);
        Organization::create(['name' => 'Switched Off', 'max_branches' => 1, 'is_active' => false]);
        $this->clinic->update(['paid_until' => today()->subDays(30)]);
        $cols = ['name', 'branches', 'plan', 'usage', 'last_seen', 'actions'];
        $skip = ['branches', 'plan', 'usage', 'last_seen', 'actions'];
        $this->actingAs($this->owner);

        $this->assertSame(4, $this->dt('/platform/organizations', $cols, '', ['filter' => 'all'], $skip)->json('recordsTotal'));   // plus the original clinic
        $this->assertSame(['Payer Clinic'], collect($this->dt('/platform/organizations', $cols, '', ['filter' => 'due'], $skip)->json('data'))->map(fn ($r) => strip_tags(explode('<div', $r['name'])[0]))->all());
        $this->assertSame(1, $this->dt('/platform/organizations', $cols, '', ['filter' => 'trial'], $skip)->json('recordsTotal'));
        $this->assertSame(1, $this->dt('/platform/organizations', $cols, '', ['filter' => 'suspended'], $skip)->json('recordsTotal'));
        $this->assertNotNull($trial);
    }

    public function test_the_summary_adds_up(): void
    {
        $this->pay(['amount' => '2000']);                                                                        // paid, covers 1 month
        $late = Organization::create(['name' => 'Late', 'max_branches' => 3, 'is_active' => true, 'price_per_branch' => 500, 'paid_until' => today()->subDays(2)]);
        Organization::create(['name' => 'Free Trial', 'max_branches' => 1, 'is_active' => true, 'trial_ends_at' => today()->addDays(5)]);

        $page = $this->get('/platform/organizations')->assertOk();
        $page->assertSee('₹3,500.00')             // monthly revenue: 2 × 1000 paying + 3 × 500 overdue (they still owe it)
            ->assertSee('₹2,000.00')              // collected this month
            ->assertSee('₹1,500.00 a month at stake');   // the overdue one
        $this->assertNotNull($late);
    }

    public function test_the_payments_page_lists_what_was_received(): void
    {
        $this->pay(['amount' => '2500', 'reference' => 'UPI-ABC']);

        $this->actingAs($this->owner)->get('/platform/payments')->assertOk()->assertSee('Payments received');
        $rows = $this->dt('/platform/payments', ['paid_on', 'clinic', 'amount', 'mode', 'months', 'by'], '', [], ['paid_on', 'amount', 'mode', 'months', 'by'])->assertJsonPath('recordsTotal', 1);
        $rows->assertJsonPath('data.0.amount', '₹2,500.00')->assertJsonPath('data.0.mode', 'UPI · UPI-ABC')->assertSee('Payer Clinic');
        $this->assertSame(0, $this->dt('/platform/payments', ['paid_on', 'clinic', 'amount', 'mode', 'months', 'by'], 'Nobody', [], ['paid_on', 'amount', 'mode', 'months', 'by'])->json('recordsFiltered'));
    }

    public function test_a_customer_page_shows_the_state_usage_payments_and_a_payment_form(): void
    {
        $this->pay();
        $page = $this->get("/platform/organizations/{$this->clinic->id}/edit")->assertOk();
        $page->assertSee('Paid')->assertSee('Record a payment')->assertSee('How they use it')->assertSee('Payer Main')->assertSee('UPI123')->assertSee('Your activity on this clinic');
    }

    // ═══ everything you do is written down ═══

    public function test_changes_to_a_customer_are_logged_with_before_and_after(): void
    {
        $this->actingAs($this->owner)->put("/platform/organizations/{$this->clinic->id}", [
            'name' => 'Payer Clinic', 'max_branches' => 4, 'is_active' => 1, 'grace_days' => 7, 'price_per_branch' => '1200',
        ])->assertSessionHasNoErrors();

        $log = PlatformActivity::where('event', 'updated')->firstOrFail();
        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertSame(2, $log->old_values['max_branches']);
        $this->assertSame(4, $log->new_values['max_branches']);

        $this->put("/platform/organizations/{$this->clinic->id}", ['name' => 'Payer Clinic', 'max_branches' => 4, 'is_active' => 0, 'grace_days' => 7, 'price_per_branch' => '1200']);
        $this->assertDatabaseHas('platform_activity', ['event' => 'suspended', 'organization_id' => $this->clinic->id]);
        $this->put("/platform/organizations/{$this->clinic->id}", ['name' => 'Payer Clinic', 'max_branches' => 4, 'is_active' => 1, 'grace_days' => 7, 'price_per_branch' => '1200']);
        $this->assertDatabaseHas('platform_activity', ['event' => 'reactivated']);

        $this->put("/platform/organizations/{$this->clinic->id}", ['name' => 'Payer Clinic', 'max_branches' => 4, 'is_active' => 1, 'grace_days' => 7, 'price_per_branch' => '1200']);
        $this->assertSame(1, PlatformActivity::where('event', 'updated')->count());   // saving with no change writes nothing
    }

    public function test_creating_customers_and_resetting_passwords_are_logged_and_the_log_is_readable(): void
    {
        $this->actingAs($this->owner)->post('/platform/organizations', ['clinic_name' => 'Logged Clinic', 'admin_name' => 'L', 'email' => 'logged@example.test', 'max_branches' => 1])->assertSessionHasNoErrors();
        $org = Organization::where('name', 'Logged Clinic')->firstOrFail();
        $this->post("/platform/organizations/{$org->id}/reset-password");

        $this->assertDatabaseHas('platform_activity', ['event' => 'created', 'organization_id' => $org->id]);
        $this->assertDatabaseHas('platform_activity', ['event' => 'password_reset', 'organization_id' => $org->id]);

        $this->get('/platform/activity')->assertOk();
        $rows = $this->dt('/platform/activity', ['created_at', 'who', 'clinic', 'event', 'description'], '', [], ['created_at', 'event']);
        $rows->assertJsonPath('recordsTotal', 2)->assertSee('Logged Clinic')->assertSee('Owner');
        $this->assertStringNotContainsString('password', json_encode(PlatformActivity::all()->pluck('new_values')));   // never the secret itself
    }

    public function test_invoices_of_a_lapsed_clinic_can_still_be_opened_and_printed(): void
    {
        $this->clinic->update(['paid_until' => today()->subDays(60)]);
        $patient = Patient::factory()->create(['organization_id' => $this->clinic->id, 'branch_id' => Branch::withoutGlobalScopes()->where('organization_id', $this->clinic->id)->value('id')]);
        $this->assertNotNull($patient);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());

        $this->actingAs($this->admin)->get('/invoices')->assertOk();
        $this->get('/reports')->assertOk();
    }
}
