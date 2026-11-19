<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\FollowUp;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Services\AppointmentService;
use App\Services\InvoiceService;
use App\Services\PatientService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** Two customers on one database must never meet: not in lists, links, forms, numbers, settings or reports. */
class TenancyTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private Organization $a;

    private Organization $b;

    private Branch $branchA;

    private Branch $branchB;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->branchA = Branch::main();
        $this->a = Organization::findOrFail($this->branchA->organization_id);
        $this->b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $this->branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $this->branchB->organization_id = $this->b->id;
        $this->branchB->save();

        $this->adminA = User::factory()->create(['name' => 'Admin A'])->assignRole('admin');
        $this->adminB = User::factory()->create(['name' => 'Admin B', 'organization_id' => $this->b->id])->assignRole('admin');
        $this->adminB->branches()->attach($this->branchB->id);
    }

    /** Work as a customer's first branch, the way a request does. */
    private function in(Organization $org, callable $do): mixed
    {
        $branch = $org->is($this->a) ? $this->branchA : $this->branchB;
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    /** One of everything in a customer. @return array<string, mixed> */
    private function dataFor(Organization $org, string $tag): array
    {
        return $this->in($org, function () use ($tag) {
            $doctor = Doctor::factory()->create(['name' => "Dr {$tag}", 'consultation_fee' => 0]);
            $service = Service::factory()->create(['name' => "Service {$tag}", 'default_price' => 500, 'gst_percent' => 0]);
            $patient = app(PatientService::class)->create(['name' => "Patient {$tag}", 'gender' => 'male', 'phone' => $tag === 'A' ? '9811100001' : '9811100002']);
            $invoice = app(InvoiceService::class)->create([
                'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'invoice_date' => today()->toDateString(),
                'items' => [['service_id' => $service->id, 'quantity' => 1, 'unit_price' => 500, 'discount_amount' => 0, 'gst_percent' => 0]], 'pay_amount' => 0,
            ]);
            $visit = Visit::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'visit_date' => today()->toDateString(), 'chief_complaint' => 'x']);
            $followUp = FollowUp::factory()->create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id]);
            $appointment = app(AppointmentService::class)->book(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => '10:00', 'duration_minutes' => 15]);
            $department = Department::factory()->create(['name' => "Dept {$tag}"]);
            $employee = Employee::factory()->create(['name' => "Staff {$tag}"]);

            return compact('doctor', 'service', 'patient', 'invoice', 'visit', 'followUp', 'appointment', 'department', 'employee');
        });
    }

    // ═══ nothing from the other customer is visible ═══

    public function test_every_record_page_of_another_customer_is_not_found(): void
    {
        $x = $this->dataFor($this->b, 'B');
        $this->dataFor($this->a, 'A');
        $this->actingAs($this->adminA);

        foreach ([
            "/patients/{$x['patient']->id}", "/patients/{$x['patient']->id}/edit", "/invoices/{$x['invoice']->id}", "/invoices/{$x['invoice']->id}/print",
            "/visits/{$x['visit']->id}", "/follow-ups/{$x['followUp']->id}", "/appointments/{$x['appointment']->id}", "/appointments/{$x['appointment']->id}/slip",
            "/doctors/{$x['doctor']->id}/edit", "/services/{$x['service']->id}/edit", "/departments/{$x['department']->id}/edit",
            "/employees/{$x['employee']->id}", "/users/{$this->adminB->id}/edit", "/branches/{$this->branchB->id}/edit",
        ] as $url) {
            $this->get($url)->assertNotFound($url);
        }
        $this->post("/appointments/{$x['appointment']->id}/confirm", ['via' => 'phone'])->assertNotFound();
        $this->post("/invoices/{$x['invoice']->id}/cancel", ['reason' => 'x'])->assertNotFound();
    }

    public function test_lists_and_search_show_only_the_signed_in_customers_records(): void
    {
        $this->dataFor($this->b, 'B');
        $this->dataFor($this->a, 'A');
        $this->actingAs($this->adminA);

        $count = fn (string $url, array $cols, array $skip = []) => $this->dt($url, $cols, '', [], $skip)->json('recordsTotal');
        $this->assertSame(1, $count('/patients', ['uhid', 'name', 'age', 'phone', 'actions'], ['age', 'actions']));
        $this->assertSame(1, $count('/invoices', ['invoice_number', 'patient', 'doctor', 'grand_total', 'paid_amount', 'balance_amount', 'status'], ['patient', 'doctor']));
        $this->assertSame(1, $count('/visits', ['visit_date', 'patient', 'doctor', 'chief_complaint', 'actions'], ['patient', 'doctor', 'actions']));
        $this->assertSame(1, $count('/doctors', ['name', 'specialization', 'department', 'fee', 'status', 'actions'], ['department', 'fee', 'status', 'actions']));
        $this->assertSame(1, $count('/users', ['name', 'email', 'phone', 'role', 'branches', 'employee', 'is_active', 'actions'], ['role', 'branches', 'employee', 'actions']));

        $this->getJson('/patients/search?q=Patient')->assertJsonCount(1, 'results')->assertJsonPath('results.0.name', 'Patient A');
        $this->getJson('/patients/search?q=9811100002')->assertJsonCount(0, 'results');   // the other customer's number
    }

    public function test_all_branches_mode_never_crosses_into_another_customer(): void
    {
        $this->dataFor($this->b, 'B');
        $this->dataFor($this->a, 'A');
        $second = new Branch(['name' => 'A Two', 'code' => 'TWO', 'is_active' => true]);
        $second->organization_id = $this->a->id;
        $second->save();

        $this->actingAs($this->adminA)->post('/branch/switch', ['branch' => 'all'])->assertSessionHas('success');
        $this->dt('/patients', ['uhid', 'name', 'age', 'phone', 'actions'], '', [], ['age', 'actions'])->assertJsonPath('recordsTotal', 1);
        $this->get('/reports/invoices?from='.today()->toDateString())->assertOk()->assertSee('₹500')->assertDontSee('₹1,000');
    }

    public function test_a_customer_cannot_use_anothers_records_in_a_form(): void
    {
        $x = $this->dataFor($this->b, 'B');
        $mine = $this->dataFor($this->a, 'A');
        $this->actingAs($this->adminA);

        $bill = fn (array $over) => $this->post('/invoices', array_merge([
            'patient_id' => $mine['patient']->id, 'doctor_id' => $mine['doctor']->id, 'invoice_date' => today()->toDateString(),
            'items' => [['service_id' => $mine['service']->id, 'quantity' => 1, 'unit_price' => '500', 'discount_amount' => 0, 'gst_percent' => 0]],
            'discount_type' => 'amount', 'discount_value' => 0, 'pay_amount' => 0, 'pay_mode' => 'cash',
        ], $over));

        $bill(['patient_id' => $x['patient']->id])->assertSessionHasErrors('patient_id');
        $bill(['doctor_id' => $x['doctor']->id])->assertSessionHasErrors('doctor_id');
        $bill(['items' => [['service_id' => $x['service']->id, 'quantity' => 1, 'unit_price' => '500', 'discount_amount' => 0, 'gst_percent' => 0]]])->assertSessionHasErrors('items.0.service_id');
        $bill([])->assertSessionHasNoErrors();

        $this->post('/visits', ['patient_id' => $x['patient']->id, 'doctor_id' => $mine['doctor']->id, 'visit_date' => today()->toDateString(), 'chief_complaint' => 'x'])->assertSessionHasErrors('patient_id');
        $this->post('/appointments', ['patient_id' => $mine['patient']->id, 'doctor_id' => $x['doctor']->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => '11:00'])->assertSessionHasErrors('doctor_id');
        $this->post('/follow-ups', ['patient_id' => $x['patient']->id, 'doctor_id' => $mine['doctor']->id, 'follow_up_date' => today()->addDay()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors('patient_id');
    }

    public function test_users_and_branches_cannot_be_borrowed_across_customers(): void
    {
        $this->actingAs($this->adminA)->post('/users', [
            'name' => 'New', 'email' => 'new@a.test', 'role' => 'receptionist', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'is_active' => 1, 'branches' => [$this->branchB->id],
        ])->assertSessionHasErrors('branches.0');

        $this->actingAs($this->adminA)->post('/branch/switch', ['branch' => $this->branchB->id])->assertForbidden();
        $this->assertCount(1, $this->adminA->accessibleBranches());
        $this->assertSame([$this->branchB->id], $this->adminB->accessibleBranches()->pluck('id')->all());
    }

    // ═══ each customer has its own numbers, names and settings ═══

    public function test_numbers_start_from_one_for_each_customer(): void
    {
        $a = $this->dataFor($this->a, 'A');
        $b = $this->dataFor($this->b, 'B');

        $this->assertSame('PAT-'.now()->year.'-00001', $a['patient']->uhid);
        $this->assertSame('PAT-'.now()->year.'-00001', $b['patient']->uhid);
        $this->assertSame('INV-'.now()->year.'-00001', $a['invoice']->invoice_number);
        $this->assertSame('INV-'.now()->year.'-00001', $b['invoice']->invoice_number);
        $this->assertSame('APT-'.now()->year.'-00001', $b['appointment']->booking_number);
    }

    public function test_the_same_names_and_codes_can_exist_in_two_customers_but_not_twice_in_one(): void
    {
        $this->dataFor($this->a, 'A');
        $this->dataFor($this->b, 'B');

        $this->actingAs($this->adminB);
        $this->post('/departments', ['name' => 'Dept A', 'is_active' => 1])->assertSessionHasNoErrors();      // A has it, B may too
        $this->post('/departments', ['name' => 'Dept A', 'is_active' => 1])->assertSessionHasErrors('name');    // not twice in B
        $this->post('/branches', ['name' => 'Another', 'code' => 'MAIN', 'is_active' => 1])->assertSessionHasErrors('code');   // B already has MAIN
        $this->assertSame(2, Branch::withoutGlobalScopes()->where('code', 'MAIN')->count());                     // A's and B's, side by side
    }

    public function test_settings_are_private_to_each_customer(): void
    {
        Setting::setMany(['hospital_name' => 'Alpha Clinic', 'invoice_prefix' => 'ALP'], $this->a->id);
        Setting::setMany(['hospital_name' => 'Beta Clinic', 'invoice_prefix' => 'BET'], $this->b->id);

        $this->actingAs($this->adminA)->get('/dashboard')->assertSee('Alpha Clinic')->assertDontSee('Beta Clinic');
        $this->actingAs($this->adminB)->get('/dashboard')->assertSee('Beta Clinic')->assertDontSee('Alpha Clinic');

        $this->actingAs($this->adminB)->put('/settings', ['hospital_name' => 'Beta Renamed', 'invoice_prefix' => 'BTX', 'receipt_prefix' => 'RCP', 'patient_prefix' => 'PAT'])->assertSessionHasNoErrors();
        $this->assertSame('Beta Renamed', Setting::get('hospital_name', null, $this->b->id));
        $this->assertSame('Alpha Clinic', Setting::get('hospital_name', null, $this->a->id));

        $bill = $this->dataFor($this->a, 'A')['invoice'];
        $this->assertStringStartsWith('ALP-', $bill->invoice_number);   // A's prefix, untouched by B
    }

    public function test_each_customers_logo_is_served_only_to_them(): void
    {
        Storage::fake('public');
        $this->actingAs($this->adminA)->put('/settings', ['hospital_name' => 'Alpha', 'invoice_prefix' => 'INV', 'receipt_prefix' => 'RCP', 'patient_prefix' => 'PAT',
            'hospital_logo' => UploadedFile::fake()->image('logo.png', 100, 100)])->assertSessionHasNoErrors();

        $this->actingAs($this->adminA)->get('/brand/logo')->assertOk();
        $this->actingAs($this->adminB)->get('/brand/logo')->assertNotFound();
    }

    public function test_the_login_page_is_neutral_when_there_are_several_customers(): void
    {
        Setting::setMany(['hospital_name' => 'Alpha Clinic'], $this->a->id);

        $this->get('/login')->assertOk()->assertDontSee('Alpha Clinic')->assertSee(config('app.name'));
    }

    public function test_reports_and_the_dashboard_only_count_the_customers_own_money(): void
    {
        $this->dataFor($this->a, 'A');
        $this->dataFor($this->b, 'B');
        $this->in($this->b, fn () => app(InvoiceService::class)->create([
            'patient_id' => Patient::first()->id, 'invoice_date' => today()->toDateString(),
            'items' => [['service_id' => Service::first()->id, 'quantity' => 4, 'unit_price' => 500, 'discount_amount' => 0, 'gst_percent' => 0]], 'pay_amount' => 0,
        ]));

        $this->actingAs($this->adminA)->get('/reports/invoices?from='.today()->toDateString())->assertOk()->assertSee('₹500')->assertDontSee('₹2,500');
        $this->actingAs($this->adminB)->get('/reports/invoices?from='.today()->toDateString())->assertOk()->assertSee('₹2,500');
        $this->actingAs($this->adminA)->get('/audit-log')->assertOk();
        $this->actingAs($this->adminA)->getJson('/audit-log', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('Patient B');
    }

    // ═══ plan limits (you charge per branch) ═══

    public function test_a_customer_cannot_exceed_the_branches_they_pay_for(): void
    {
        $this->b->update(['max_branches' => 1]);
        $this->actingAs($this->adminB)->get('/branches')->assertOk()->assertSee('Your plan includes')->assertDontSee('New branch');
        $this->post('/branches', ['name' => 'Second', 'code' => 'SEC', 'is_active' => 1])->assertSessionHasErrors('name');
        $this->assertSame(1, $this->b->branches()->count());

        $this->b->update(['max_branches' => 2]);
        $this->post('/branches', ['name' => 'Second', 'code' => 'SEC', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->b->branches()->count());
        $this->post('/branches', ['name' => 'Third', 'code' => 'THR', 'is_active' => 1])->assertSessionHasErrors('name');

        // switching one off frees the place; switching it back on is subject to the limit again
        $second = Branch::where('code', 'SEC')->firstOrFail();
        $this->put("/branches/{$second->id}", ['name' => 'Second', 'code' => 'SEC', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->post('/branches', ['name' => 'Third', 'code' => 'THR', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put("/branches/{$second->id}", ['name' => 'Second', 'code' => 'SEC', 'is_active' => 1])->assertSessionHasErrors('name');
    }

    public function test_the_first_customer_from_before_tenancy_is_not_limited(): void
    {
        $this->assertSame(1000, $this->a->max_branches);
    }

    public function test_a_suspended_customer_is_locked_out(): void
    {
        $this->actingAs($this->adminB)->get('/dashboard')->assertOk();
        $this->b->update(['is_active' => false]);

        $this->actingAs($this->adminB)->get('/dashboard')->assertRedirect('/login');
        $this->actingAs($this->adminA)->get('/dashboard')->assertOk();   // others carry on
    }

    // ═══ sign-up ═══

    private function signup(array $over = []): array
    {
        return array_merge(['clinic_name' => 'Gamma Dental', 'name' => 'Dr Gamma', 'email' => 'gamma@example.test', 'phone' => '9811122200', 'password' => 'secret123', 'password_confirmation' => 'secret123'], $over);
    }

    public function test_sign_up_is_off_unless_switched_on(): void
    {
        $this->get('/start')->assertNotFound();
        $this->post('/start', $this->signup())->assertNotFound();
        $this->get('/login')->assertDontSee('Start your clinic');
    }

    public function test_a_new_clinic_signs_itself_up_with_its_own_empty_space(): void
    {
        config(['clinic.allow_signup' => true, 'clinic.default_branch_limit' => 1, 'clinic.trial_days' => 14]);
        $this->dataFor($this->a, 'A');

        $this->get('/login')->assertSee('Start your clinic');
        $this->get('/start')->assertOk()->assertSee('Start your clinic');
        $this->post('/start', $this->signup())->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();

        $org = Organization::where('name', 'Gamma Dental')->firstOrFail();
        $this->assertSame(1, $org->max_branches);
        $this->assertTrue($org->isOnTrial());
        $this->assertSame(1, $org->branches()->count());
        $user = User::where('email', 'gamma@example.test')->firstOrFail();
        $this->assertSame($org->id, $user->organization_id);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Gamma Dental', Setting::get('hospital_name', null, $org->id));

        // inside, they see their own name and nothing of anyone else's data
        $this->get('/dashboard')->assertOk()->assertSee('Gamma Dental');
        $this->dt('/patients', ['uhid', 'name', 'age', 'phone', 'actions'], '', [], ['age', 'actions'])->assertJsonPath('recordsTotal', 0);
        $this->get('/branches')->assertOk()->assertSee('Your plan includes');
        $this->post('/branches', ['name' => 'More', 'code' => 'MOR', 'is_active' => 1])->assertSessionHasErrors('name');   // one branch paid for
    }

    public function test_sign_up_validation(): void
    {
        config(['clinic.allow_signup' => true]);

        $this->post('/start', $this->signup(['clinic_name' => '']))->assertSessionHasErrors('clinic_name');
        $this->post('/start', $this->signup(['email' => $this->adminA->email]))->assertSessionHasErrors('email');
        $this->post('/start', $this->signup(['password_confirmation' => 'nope']))->assertSessionHasErrors('password');
        $this->post('/start', $this->signup(['phone' => '123']))->assertSessionHasErrors('phone');
        $this->assertSame(0, Organization::where('name', 'Gamma Dental')->count());
    }

    // ═══ platform owner ═══

    private function owner(): User
    {
        $owner = new User(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'secret123', 'is_active' => true]);
        $owner->is_super_admin = true;
        $owner->save();

        return $owner;
    }

    public function test_only_the_platform_owner_sees_the_customer_list(): void
    {
        $this->actingAs($this->adminA)->get('/platform/organizations')->assertForbidden();
        $this->actingAs($this->adminA)->get("/platform/organizations/{$this->b->id}/edit")->assertForbidden();
        $this->actingAs($this->adminA)->put("/platform/organizations/{$this->b->id}", ['name' => 'Hacked', 'max_branches' => 99, 'is_active' => 1, 'grace_days' => 7])->assertForbidden();

        $this->actingAs($this->owner());
        $this->get('/platform/organizations')->assertOk()->assertSee('Customers');
        $rows = $this->dt('/platform/organizations', ['name', 'branches', 'users_count', 'is_active', 'created_at', 'actions'], '', [], ['branches', 'users_count', 'is_active', 'actions']);
        $rows->assertJsonPath('recordsTotal', 2)->assertSee('Beta Clinic')->assertSee('1 of 2')->assertSee('1 of 1000');
    }

    public function test_the_platform_owner_sets_the_branch_limit_and_can_suspend(): void
    {
        $this->actingAs($this->owner())->put("/platform/organizations/{$this->b->id}", ['name' => 'Beta Clinic', 'max_branches' => 5, 'is_active' => 0, 'notes' => 'Paid till March', 'grace_days' => 7])->assertSessionHasNoErrors();

        $this->b->refresh();
        $this->assertSame(5, $this->b->max_branches);
        $this->assertFalse($this->b->is_active);
        $this->assertSame('Paid till March', $this->b->notes);

        $this->put("/platform/organizations/{$this->b->id}", ['name' => 'Beta Clinic', 'max_branches' => 0, 'is_active' => 1, 'grace_days' => 7])->assertSessionHasErrors('max_branches');
    }

    public function test_the_platform_owner_has_no_clinic_and_is_never_listed_in_one(): void
    {
        $owner = $this->owner();
        $this->assertNull($owner->organization_id);

        $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('platform.organizations.index'));
        $this->actingAs($owner)->get('/patients')->assertRedirect(route('platform.organizations.index'));

        $this->actingAs($this->adminA)->getJson('/users', ['X-Requested-With' => 'XMLHttpRequest'])->assertDontSee('owner@platform.test');
    }

    public function test_a_clinic_admin_does_not_get_platform_powers_from_the_admin_role(): void
    {
        $this->assertFalse($this->adminA->can('platform'));
        $this->actingAs($this->adminA)->get('/dashboard')->assertOk()->assertDontSee('Customers');
    }

    public function test_the_platform_owner_creates_a_customer_and_gets_the_login_to_send(): void
    {
        $this->actingAs($this->owner())->get('/platform/organizations/create')->assertOk()->assertSee('Create customer');

        $response = $this->post('/platform/organizations', [
            'clinic_name' => 'Delta Clinic', 'admin_name' => 'Dr Delta', 'email' => 'delta@example.test', 'phone' => '9811133300', 'max_branches' => 3, 'trial_days' => 7,
        ])->assertSessionHasNoErrors();

        $org = Organization::where('name', 'Delta Clinic')->firstOrFail();
        $response->assertRedirect(route('platform.organizations.edit', $org));
        $this->assertSame(3, $org->max_branches);
        $this->assertTrue($org->isOnTrial());
        $this->assertSame(1, $org->branches()->count());
        $admin = User::where('email', 'delta@example.test')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertSame($org->id, $admin->organization_id);
        $this->assertSame('Delta Clinic', Setting::get('hospital_name', null, $org->id));

        // the page shows the message to send, including a working generated password (once)
        $handover = session('handover');
        $this->assertSame('delta@example.test', $handover['email']);
        $this->assertGreaterThanOrEqual(10, strlen($handover['password']));
        $page = $this->get(route('platform.organizations.edit', $org))->assertOk();
        $page->assertSee('Send this to the customer')->assertSee($handover['password'])->assertSee('delta@example.test')->assertSee('Reset admin password');
        $this->get(route('platform.organizations.edit', $org))->assertDontSee('Send this to the customer');   // gone on the next visit

        // and the customer can really sign in with it, into their own empty clinic
        auth()->logout();
        $this->post('/login', ['email' => 'delta@example.test', 'password' => $handover['password']])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('Delta Clinic');
    }

    public function test_a_chosen_password_is_used_and_checks_apply(): void
    {
        $this->actingAs($this->owner());
        $base = ['clinic_name' => 'Echo', 'admin_name' => 'Dr Echo', 'email' => 'echo@example.test', 'max_branches' => 1];

        $this->post('/platform/organizations', $base + ['password' => 'short'])->assertSessionHasErrors('password');
        $this->post('/platform/organizations', array_merge($base, ['email' => $this->adminA->email]))->assertSessionHasErrors('email');
        $this->post('/platform/organizations', array_merge($base, ['clinic_name' => '']))->assertSessionHasErrors('clinic_name');
        $this->post('/platform/organizations', array_merge($base, ['max_branches' => 0]))->assertSessionHasErrors('max_branches');

        $this->post('/platform/organizations', $base + ['password' => 'chosen-pass-1'])->assertSessionHasNoErrors();
        $this->assertSame('chosen-pass-1', session('handover')['password']);
        $this->assertTrue(Hash::check('chosen-pass-1', User::where('email', 'echo@example.test')->value('password')));
    }

    public function test_only_the_platform_owner_can_create_customers_or_reset_passwords(): void
    {
        $payload = ['clinic_name' => 'Nope', 'admin_name' => 'x', 'email' => 'nope@example.test', 'max_branches' => 1];

        $this->actingAs($this->adminA)->get('/platform/organizations/create')->assertForbidden();
        $this->post('/platform/organizations', $payload)->assertForbidden();
        $this->post("/platform/organizations/{$this->b->id}/reset-password")->assertForbidden();
        $this->assertSame(0, Organization::where('name', 'Nope')->count());
    }

    public function test_the_platform_owner_can_reset_a_customers_admin_password(): void
    {
        $this->actingAs($this->owner())->post("/platform/organizations/{$this->b->id}/reset-password")->assertRedirect(route('platform.organizations.edit', $this->b));
        $new = session('handover')['password'];

        $this->assertTrue(Hash::check($new, $this->adminB->fresh()->password));
        $this->assertFalse(Hash::check('password', $this->adminB->fresh()->password));
    }

    public function test_the_owner_login_can_be_created_from_the_command_line(): void
    {
        $this->artisan('clinic:make-owner', ['email' => 'Boss@Example.test', '--password' => 'long-secret-1'])->assertSuccessful();

        $owner = User::withoutGlobalScopes()->where('email', 'boss@example.test')->firstOrFail();
        $this->assertTrue($owner->is_super_admin);
        $this->assertNull($owner->organization_id);
        $this->post('/login', ['email' => 'boss@example.test', 'password' => 'long-secret-1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('platform.organizations.index'));

        // running it again resets the password; it never turns a clinic's login into the owner
        $this->artisan('clinic:make-owner', ['email' => 'boss@example.test', '--password' => 'another-secret-2'])->assertSuccessful();
        $this->assertTrue(Hash::check('another-secret-2', $owner->fresh()->password));
        $this->artisan('clinic:make-owner', ['email' => $this->adminA->email, '--password' => 'long-secret-1'])->assertFailed();
        $this->assertFalse($this->adminA->fresh()->is_super_admin);
        $this->artisan('clinic:make-owner', ['email' => 'short@example.test', '--password' => 'abc'])->assertFailed();
        $this->artisan('clinic:make-owner', ['email' => 'weak@example.test', '--password' => 'onlyletters'])->assertFailed();   // the staff password rule applies

        // asked for the password (hidden, twice) when --password is left out
        $this->artisan('clinic:make-owner', ['email' => 'asked@example.test'])
            ->expectsQuestion('Password (hidden; press Enter to generate one)', 'typed-secret-3')
            ->expectsQuestion('Confirm the password', 'typed-secret-3')->assertSuccessful();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('typed-secret-3', User::withoutGlobalScopes()->where('email', 'asked@example.test')->value('password')));
        $this->artisan('clinic:make-owner', ['email' => 'mismatch@example.test'])
            ->expectsQuestion('Password (hidden; press Enter to generate one)', 'typed-secret-3')
            ->expectsQuestion('Confirm the password', 'typed-secret-4')->assertFailed();
        $this->artisan('clinic:make-owner', ['email' => 'cli@example.test', '--password' => 'long-secret-1'])->expectsOutputToContain('shell history')->assertSuccessful();
    }
}
