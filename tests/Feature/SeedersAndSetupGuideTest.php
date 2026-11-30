<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\InventoryCategory;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\SetupGuideService;
use App\Support\CurrentBranch;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** B-2: a fresh install has no demo data and no default login; the setup guide ticks from real data. */
class SeedersAndSetupGuideTest extends TestCase
{
    use RefreshDatabase;

    // ---- seeders -------------------------------------------------------------------------------------------------

    public function test_a_fresh_install_has_permissions_but_no_demo_data_and_no_login(): void
    {
        config(['clinic.admin.email' => null, 'clinic.super_admin.email' => null]);

        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, DB::table('permissions')->count());
        $this->assertSame(0, User::withoutGlobalScopes()->count());
        foreach (['patients', 'doctors', 'employees', 'invoices', 'payments', 'appointments', 'services', 'departments', 'inventory_items', 'enquiries'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "$table must be empty on a fresh install");
        }
        $this->assertSame(1, Organization::count());   // the placeholder every migration creates
        $this->assertTrue(Organization::first()->isPlaceholder());
    }

    public function test_admin_email_creates_an_admin_with_the_given_password(): void
    {
        config(['clinic.admin.email' => 'owner@myclinic.example', 'clinic.admin.password' => 'Chosen-Pass-123']);

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'owner@myclinic.example')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue(Hash::check('Chosen-Pass-123', $admin->password));
        $this->assertSame(0, DB::table('patients')->count());
    }

    public function test_admin_email_without_a_password_generates_one_and_prints_it_once_in_any_environment(): void
    {
        config(['clinic.admin.email' => 'owner@myclinic.example', 'clinic.admin.password' => null]);

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])->expectsOutputToContain('Admin created: owner@myclinic.example')->assertSuccessful();

        $admin = User::where('email', 'owner@myclinic.example')->firstOrFail();
        $this->assertFalse(Hash::check(AdminUserSeeder::DEMO_PASSWORD, $admin->password));
        $this->assertFalse(Hash::check('', $admin->password));
    }

    public function test_reseeding_never_changes_an_existing_admins_password(): void
    {
        config(['clinic.admin.email' => 'owner@myclinic.example', 'clinic.admin.password' => 'First-Pass-123']);
        $this->seed(DatabaseSeeder::class);
        config(['clinic.admin.password' => 'Another-Pass-456']);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('First-Pass-123', User::where('email', 'owner@myclinic.example')->firstOrFail()->password));
        $this->assertSame(1, User::where('email', 'owner@myclinic.example')->count());
    }

    public function test_the_demo_seeder_still_works_on_purpose_with_or_without_admin_email(): void
    {
        config(['clinic.admin.email' => null]);
        $this->seed(DemoDataSeeder::class);
        $this->assertTrue(User::where('email', 'admin@clinic.test')->firstOrFail()->hasRole('admin'));
        $this->assertGreaterThan(0, DB::table('patients')->count());
    }

    // ---- setup guide ---------------------------------------------------------------------------------------------

    private function configuredClinicAdmin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        DB::table('organizations')->where('id', Organization::first()->id)->update(['setup_state' => 'configured']);

        return User::factory()->create()->assignRole('admin');
    }

    /** @return array<string, bool> */
    private function ticks(User $user): array
    {
        $this->actingAs($user);

        return collect(app(SetupGuideService::class)->items())->pluck('done', 'key')->all();
    }

    public function test_the_guide_starts_empty_and_each_item_ticks_from_real_data(): void
    {
        $admin = $this->configuredClinicAdmin();
        Branch::query()->update(['address' => null, 'phone' => null]);
        $this->assertSame(['branch' => false, 'doctors' => false, 'employees' => false, 'services' => false, 'inventory' => false, 'billing' => false,
            'specialties' => false, 'doctor_logins' => false, 'staff' => false, 'medicines' => false, 'pharmacy' => false, 'tests' => false], $this->ticks($admin));

        Branch::query()->update(['address' => '1 Main Road', 'phone' => '9000000001']);
        $this->assertTrue($this->ticks($admin)['branch']);

        Doctor::factory()->create();
        $this->assertTrue($this->ticks($admin)['doctors']);

        Employee::factory()->create();
        $this->assertTrue($this->ticks($admin)['employees']);

        Service::doctorConsultation();   // the system's own zero-priced row does not count as "your fees"
        $this->assertFalse($this->ticks($admin)['services']);
        Service::create(['name' => 'Scaling', 'category' => 'procedure', 'default_price' => 800, 'gst_percent' => 0, 'is_active' => true]);
        $this->assertTrue($this->ticks($admin)['services']);

        InventoryCategory::create(['name' => 'Disposables', 'is_active' => true]);
        $this->assertTrue($this->ticks($admin)['inventory']);

        Setting::setMany(['hospital_address' => '1 Main Road', 'hospital_phone' => '9000000001']);
        $this->assertTrue($this->ticks($admin)['billing']);
    }

    public function test_the_guide_disappears_when_everything_is_done(): void
    {
        $admin = $this->configuredClinicAdmin();
        Branch::query()->update(['address' => '1 Main Road', 'phone' => '9000000001']);
        Doctor::factory()->create();
        Employee::factory()->create();
        Service::create(['name' => 'Scaling', 'category' => 'procedure', 'default_price' => 800, 'gst_percent' => 0, 'is_active' => true]);
        InventoryCategory::create(['name' => 'Disposables', 'is_active' => true]);
        Setting::setMany(['hospital_address' => '1 Main Road', 'hospital_phone' => '9000000001']);
        $this->actingAs($admin);

        // the six basics alone are not enough any more: the optional steps are also asked about until done or marked "not needed"
        $this->assertNotNull(app(SetupGuideService::class)->forUser($admin));
        foreach (app(SetupGuideService::class)->skippableKeys() as $key) {
            $this->actingAs($admin)->post("/setup-guide/{$key}/skip")->assertRedirect();
        }
        $this->assertNull(app(SetupGuideService::class)->forUser($admin));
        $this->assertSame('', trim(view('dashboard._setup-guide')->render()));
    }

    public function test_visibility_rules(): void
    {
        $admin = $this->configuredClinicAdmin();
        $this->actingAs($admin);
        $this->assertNotNull(app(SetupGuideService::class)->forUser($admin));
        $this->assertStringContainsString('Set up your clinic', view('dashboard._setup-guide')->render());

        // staff who are not clinic admins never see it
        foreach (['receptionist', 'doctor'] as $role) {
            $staff = User::factory()->create()->assignRole($role);
            $this->actingAs($staff);
            $this->assertNull(app(SetupGuideService::class)->forUser($staff), $role);
            $this->assertSame('', trim(view('dashboard._setup-guide')->render()));
        }

        // the platform owner never does
        $owner = new User(['name' => 'Owner', 'email' => 'owner@x.test', 'password' => 'x', 'is_active' => true]);
        $owner->is_super_admin = true;
        $owner->save();
        $this->assertNull(app(SetupGuideService::class)->forUser($owner));
    }

    public function test_the_guide_only_counts_the_signed_in_clinics_data(): void
    {
        $admin = $this->configuredClinicAdmin();
        $other = Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]);
        DB::table('services')->insert(['organization_id' => $other->id, 'name' => 'Theirs', 'category' => 'procedure', 'default_price' => '500.00', 'gst_percent' => '0', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inventory_categories')->insert(['organization_id' => $other->id, 'name' => 'Theirs', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        app(CurrentBranch::class)->set(null, Branch::query()->firstOrFail());   // what ResolveBranch does on a real request
        $ticks = $this->ticks($admin);

        $this->assertFalse($ticks['services']);
        $this->assertFalse($ticks['inventory']);
    }

    public function test_every_item_links_to_a_real_screen(): void
    {
        $admin = $this->configuredClinicAdmin();
        $this->actingAs($admin);

        foreach (app(SetupGuideService::class)->items() as $item) {
            $this->get($item['url'])->assertOk();
        }
    }

    public function test_the_new_steps_tick_from_real_data(): void
    {
        $admin = $this->configuredClinicAdmin();
        $ticks = fn () => $this->ticks($admin);

        $dr = Doctor::factory()->create(['user_id' => null]);
        $this->assertFalse($ticks()['doctor_logins']);
        $dr->forceFill(['user_id' => User::factory()->create()->assignRole('doctor')->id])->save();
        $this->assertTrue($ticks()['doctor_logins']);

        $this->assertFalse($ticks()['staff']);
        User::factory()->create()->assignRole('receptionist');
        $this->assertTrue($ticks()['staff']);

        $this->assertFalse($ticks()['medicines']);
        (new \App\Models\Medicine(['name' => 'Paracetamol', 'is_active' => true]))->save();
        $this->assertTrue($ticks()['medicines']);

        $this->assertFalse($ticks()['pharmacy']);
        Setting::setMany(['pharmacy_enabled' => '0']);   // deciding "no" is a decision too
        $this->assertTrue($ticks()['pharmacy']);

        $this->assertFalse($ticks()['tests']);
        (new \App\Models\Investigation(['name' => 'CBC', 'category' => 'laboratory', 'is_active' => true]))->save();
        $this->assertTrue($ticks()['tests']);

        $this->assertFalse($ticks()['specialties']);
        DB::table('organizations')->where('id', $admin->organization_id)->update(['specialty_state' => 'confirmed']);
        $this->assertTrue($ticks()['specialties']);
    }

    public function test_an_optional_step_can_be_marked_not_needed_but_only_by_the_admin_and_only_for_this_clinic(): void
    {
        $admin = $this->configuredClinicAdmin();
        $this->actingAs($admin)->post('/setup-guide/tests/skip')->assertRedirect();
        $this->assertTrue($this->ticks($admin)['tests']);
        $this->assertFalse($this->ticks($admin)['medicines']);

        $this->actingAs($admin)->post('/setup-guide/branch/skip')->assertNotFound();   // the basics cannot be skipped
        $this->assertFalse($this->ticks($admin)['branch']);
        $this->actingAs(User::factory()->create()->assignRole('receptionist'))->post('/setup-guide/medicines/skip')->assertForbidden();
        $this->assertFalse($this->ticks($admin)['medicines']);

        $other = Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]);
        $this->assertSame(0, DB::table('settings')->where('organization_id', $other->id)->where('key', 'setup_guide_skipped')->count());
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Not needed');
    }
}
