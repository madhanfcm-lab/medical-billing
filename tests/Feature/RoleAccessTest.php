<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\OrganizationRolePermission;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Services\PharmacyService;
use App\Services\RolePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** "Roles & access": a clinic's admin adjusts what a shared role may do in THAT clinic. Shared defaults and other clinics are never affected. */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    private User $drUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->actingAs($this->admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);
    }

    private function save(string $role, array $permissions, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->admin)->put("/settings/roles/{$role}", ['permissions' => $permissions]);
    }

    private function secondClinic(): array
    {
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branch = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $b->id;
        $branch->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branch->id);
        $ritaB = User::factory()->create(['organization_id' => $b->id])->assignRole('receptionist');
        $ritaB->branches()->attach($branch->id);

        return [$b, $adminB, $ritaB];
    }

    public function test_nothing_changes_until_an_admin_changes_something(): void
    {
        $this->assertSame(0, OrganizationRolePermission::count());
        $this->assertFalse($this->rita->can('pharmacy.view'));
        $this->assertTrue($this->rita->can('invoices.create'));
        $this->assertTrue($this->drUser->can('prescriptions.manage'));
        $this->actingAs($this->rita)->get('/pharmacy')->assertForbidden();
    }

    public function test_only_an_admin_can_open_or_change_the_screen(): void
    {
        $this->actingAs($this->admin)->get('/settings/roles')->assertOk()->assertSee('Roles &amp; access', false)->assertSee('Receptionist');
        foreach ([$this->rita, $this->drUser] as $u) {
            $this->actingAs($u)->get('/settings/roles')->assertForbidden();
            $this->save('receptionist', ['pharmacy.view'], $u)->assertForbidden();
        }
        $this->assertSame(0, OrganizationRolePermission::count());
    }

    public function test_granting_a_permission_gives_it_to_everyone_with_that_role_in_this_clinic_at_once(): void
    {
        $other = User::factory()->create()->assignRole('receptionist');
        $keep = array_values(array_diff(app(RolePermissionService::class)->defaults('receptionist'), ['users.manage', 'settings.manage', 'branches.manage', 'api.access']));
        $this->save('receptionist', array_merge($keep, ['pharmacy.view', 'pharmacy.dispense']))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($this->rita->fresh()->can('pharmacy.dispense'));
        $this->actingAs($this->rita->fresh())->get('/pharmacy')->assertOk();
        $this->actingAs($other->fresh())->get('/pharmacy')->assertOk();
        $this->actingAs($this->rita->fresh())->get('/dashboard')->assertOk()->assertSee('Pharmacy');   // the menu follows the permission
        $this->assertFalse($this->drUser->fresh()->can('pharmacy.view'), 'another role was affected');
        $this->assertSame(2, OrganizationRolePermission::where('granted', true)->count(), 'only the differences are stored');
    }

    public function test_taking_a_permission_away_blocks_the_screen_and_the_action(): void
    {
        $this->assertTrue($this->rita->can('investigations.bill'));
        $without = array_values(array_diff(app(RolePermissionService::class)->effective($this->admin->organization_id, 'receptionist'), ['investigations.bill']));
        $this->save('receptionist', $without)->assertSessionHasNoErrors();

        $rita = $this->rita->fresh();
        $this->assertFalse($rita->can('investigations.bill'));
        $this->assertTrue($rita->can('investigations.view'));
        $patient = \App\Models\Patient::factory()->create();
        $this->actingAs($rita)->post("/patients/{$patient->id}/investigations/bill", ['items' => [1]])->assertForbidden();
        $this->assertSame(1, OrganizationRolePermission::where('granted', false)->count());
    }

    public function test_an_action_always_brings_its_view_permission(): void
    {
        $this->save('lab_technician', ['pharmacy.dispense'])->assertSessionHasNoErrors();   // no "view" ticked
        $tech = User::factory()->create()->assignRole('lab_technician');
        $this->assertTrue($tech->can('pharmacy.view'));
        $this->assertTrue($tech->can('pharmacy.dispense'));
        $this->assertFalse($tech->can('investigations.result'), 'a saved list is the complete list: unticked means off');
    }

    public function test_permissions_that_control_logins_settings_branches_and_api_can_never_be_given_away(): void
    {
        $defaultCan = fn (string $p) => in_array($p, app(RolePermissionService::class)->defaults('receptionist'), true);
        $this->save('receptionist', ['users.manage', 'settings.manage', 'branches.manage', 'api.access', 'patients.view'])->assertSessionHasNoErrors();
        $rita = $this->rita->fresh();
        foreach (['users.manage', 'settings.manage', 'branches.manage', 'api.access'] as $p) {
            $this->assertSame($defaultCan($p), $rita->can($p), "$p was changed for a receptionist (it must stay exactly as the shared role has it)");
        }
        $this->assertFalse($rita->can('users.manage'));
        $this->actingAs($rita)->get('/users')->assertForbidden();
        $this->assertSame(0, OrganizationRolePermission::whereIn('permission', ['users.manage', 'settings.manage', 'branches.manage', 'api.access'])->count());
    }

    public function test_the_admin_role_cannot_be_adjusted_and_is_never_affected(): void
    {
        $this->save('admin', [])->assertNotFound();
        $this->save('platform_owner', [])->assertNotFound();
        $this->save('receptionist', [])->assertSessionHasNoErrors();   // a clinic strips a role completely
        $this->assertTrue($this->admin->fresh()->can('invoices.create'));
        $this->actingAs($this->admin->fresh())->get('/settings/roles')->assertOk();
    }

    public function test_reset_puts_the_role_back_to_the_shared_default(): void
    {
        $this->save('receptionist', ['patients.view'])->assertSessionHasNoErrors();
        $this->assertFalse($this->rita->fresh()->can('invoices.create'));
        $this->actingAs($this->admin)->delete('/settings/roles/receptionist')->assertRedirect();
        $this->assertSame(0, OrganizationRolePermission::count());
        $this->assertTrue($this->rita->fresh()->can('invoices.create'));
    }

    public function test_one_clinic_never_changes_another_clinic_or_the_shared_defaults(): void
    {
        [$b, $adminB, $ritaB] = $this->secondClinic();
        $defaultsBefore = Role::findByName('receptionist', 'web')->permissions()->pluck('name')->sort()->values()->all();

        // clinic A switches off a permission and adds another
        $this->save('receptionist', ['patients.view', 'pharmacy.view'])->assertSessionHasNoErrors();
        $this->assertTrue($this->rita->fresh()->can('pharmacy.view'));
        $this->assertFalse($this->rita->fresh()->can('invoices.create'));

        // clinic B's receptionist is exactly as before
        $ritaB = $ritaB->fresh();
        $this->assertFalse($ritaB->can('pharmacy.view'));
        $this->assertTrue($ritaB->can('invoices.create'));
        $this->assertSame($defaultsBefore, Role::findByName('receptionist', 'web')->permissions()->pluck('name')->sort()->values()->all(), 'the shared role was edited');
        $this->assertSame(0, OrganizationRolePermission::where('organization_id', $b->id)->count());

        // clinic B's admin sees and changes only B's rows
        $this->actingAs($adminB)->get('/settings/roles?role=receptionist')->assertOk();
        $rowsA = OrganizationRolePermission::where('organization_id', $this->admin->organization_id)->orderBy('id')->get(['permission', 'granted'])->toArray();
        $this->save('receptionist', ['patients.view', 'invoices.view'], $adminB)->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, OrganizationRolePermission::where('organization_id', $b->id)->count());
        $this->assertSame($rowsA, OrganizationRolePermission::where('organization_id', $this->admin->organization_id)->orderBy('id')->get(['permission', 'granted'])->toArray(), 'clinic A was changed by clinic B');
        $this->assertTrue($this->rita->fresh()->can('pharmacy.view'));
    }

    public function test_every_change_is_in_the_audit_log(): void
    {
        $this->save('receptionist', ['patients.view', 'pharmacy.view'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->delete('/settings/roles/receptionist');
        $logs = ActivityLog::where('subject_type', 'role_access')->orderBy('id')->get();
        $this->assertSame(['role access changed', 'role access reset'], $logs->pluck('event')->all());
        $this->assertContains('pharmacy.view', $logs[0]->new_values['added']);
        $this->assertContains('invoices.create', $logs[0]->new_values['removed']);
        $this->assertSame($this->admin->id, $logs[0]->user_id);
    }

    public function test_the_screen_shows_each_role_and_marks_what_differs(): void
    {
        foreach (['receptionist', 'doctor', 'pharmacist', 'lab_technician'] as $role) {
            $this->actingAs($this->admin)->get("/settings/roles?role={$role}")->assertOk()->assertSee('Save access');
        }
        $this->save('receptionist', ['patients.view', 'pharmacy.view'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/settings/roles?role=receptionist')->assertOk()->assertSee('added for this clinic')->assertSee('removed for this clinic')->assertSee('Reset to standard');
        $this->actingAs($this->admin)->get('/settings/roles?role=doctor')->assertOk()->assertDontSee('Reset to standard');
    }

    public function test_every_permission_in_the_catalogue_exists_and_every_delegable_one_is_listed(): void
    {
        $all = collect(config('permission_catalog.groups'))->flatMap(fn ($g) => array_keys($g));
        $real = \Spatie\Permission\Models\Permission::pluck('name');
        $this->assertSame([], $all->diff($real)->values()->all(), 'the screen lists a permission that does not exist');
        $unlisted = $real->diff($all)->diff(config('permission_catalog.admin_only'))->values()->all();
        $this->assertSame([], $unlisted, 'a permission cannot be managed on the screen: '.implode(', ', $unlisted));
    }
}
