<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The client website and its CMS live in a separate project now: this app keeps Coming soon at "/", the sign-ins, the panels and the portal. */
class WebsiteRemovalTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['website_visits', 'website_events', 'website_photos', 'website_treatments', 'website_articles', 'website_cases'];

    private function clinic(string $name = 'Harya Dental Care', string $slug = 'harya'): Organization
    {
        $org = Organization::create(['name' => $name, 'max_branches' => 2, 'is_active' => true]);
        $org->forceFill(['subdomain' => $slug])->save();
        $branch = new Branch(['name' => $name.' Main', 'code' => 'MAIN', 'is_active' => true, 'phone' => '0442222333']);
        $branch->organization_id = $org->id;
        $branch->save();

        return $org;
    }

    private function admin(?Organization $org = null): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['organization_id' => $org?->id ?? Organization::query()->orderBy('id')->value('id')])->assignRole('admin');
        $user->branches()->sync(Branch::query()->withoutGlobalScopes()->where('organization_id', $user->organization_id)->pluck('id')->all());

        return $user;
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_03_10_100000_remove_website_module.php');
    }

    public function test_the_website_tables_no_longer_exist_after_migrating(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertTrue(Schema::hasTable('enquiries'));   // the staff module stays
    }

    public function test_the_bare_address_is_coming_soon(): void
    {
        $this->clinic();
        $this->get('/')->assertOk()->assertSee('Coming soon');
    }

    public function test_a_clinics_root_redirects_to_its_staff_sign_in(): void
    {
        $this->clinic();

        $this->get('/harya')->assertRedirect('http://localhost/harya/login');
        $this->get('/harya/login')->assertOk();
    }

    public function test_a_clinics_subdomain_root_redirects_to_its_sign_in(): void
    {
        $this->clinic();
        config(['clinic.base_domain' => 'example.test']);

        $this->get('http://harya.example.test/')->assertRedirect('http://harya.example.test/login');
        $this->get('http://harya.example.test/about')->assertNotFound();
    }

    public function test_the_public_site_paths_are_404_with_and_without_a_clinic_name(): void
    {
        $this->clinic();

        foreach (['/harya/about', '/harya/treatments', '/harya/book', '/harya/sitemap.xml', '/about', '/treatments', '/team', '/contact', '/gallery', '/blog', '/book', '/privacy', '/sitemap.xml', '/robots.txt', '/locations/main'] as $path) {
            $this->get($path)->assertNotFound();
        }
        foreach (['/enquiry', '/track', '/harya/enquiry'] as $path) {
            $this->post($path, ['name' => 'Asha Verma', 'phone' => '9876543210', 'consent' => '1'])->assertNotFound();
        }
        $this->assertSame(0, Enquiry::query()->withoutGlobalScopes()->count());
    }

    public function test_an_unknown_clinic_name_is_a_404(): void
    {
        $this->clinic();

        foreach (['/nosuch', '/nosuch/login', '/nosuch/patient/login'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_no_website_routes_remain(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $this->assertStringStartsNotWith('website.', $name);
            $this->assertStringStartsNotWith('site.', $name);
            $this->assertStringStartsNotWith('public.', $name);
        }
        foreach (['/website', '/website/treatments', '/website/visitors', '/website/seo'] as $path) {
            $this->actingAs($this->admin())->get($path)->assertNotFound();
        }
    }

    public function test_the_website_menu_is_gone_for_admins_but_the_rest_stays(): void
    {
        $html = $this->actingAs($this->admin())->get('/dashboard')->assertOk()->getContent();

        $this->assertStringNotContainsString('/website', $html);
        $this->assertStringNotContainsString('Website visitors', $html);
        $this->assertStringNotContainsString('View Public Website', $html);
        $this->assertStringContainsString('/enquiries', $html);
        $this->assertStringContainsString('/branches', $html);
        $this->assertStringContainsString('/settings', $html);
    }

    public function test_the_website_permission_is_not_seeded(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(0, DB::table('permissions')->where('name', 'website.manage')->count());
        $this->assertGreaterThan(0, DB::table('permissions')->where('name', 'branches.manage')->count());
    }

    public function test_doctors_and_branches_are_created_and_edited_without_the_website_fields(): void
    {
        $admin = $this->actingAs($this->admin());

        foreach (['/doctors/create', '/branches/create'] as $page) {
            $html = $admin->get($page)->assertOk()->getContent();
            foreach (['show_on_website', 'website_order', 'name="bio"', 'name="languages"', 'experience_years', 'name="photo"', 'seo_title'] as $field) {
                $this->assertStringNotContainsString($field, $html, "$page $field");
            }
        }

        $admin->post('/doctors', ['name' => 'Dr. Rao', 'consultation_fee' => '300', 'qualifications' => 'MDS', 'is_active' => 1])->assertSessionHasNoErrors();
        $doctor = Doctor::where('name', 'Dr. Rao')->firstOrFail();
        $admin->get("/doctors/{$doctor->id}/edit")->assertOk();
        $admin->put("/doctors/{$doctor->id}", ['name' => 'Dr. Rao K', 'consultation_fee' => '350', 'is_active' => 1, 'bio' => 'ignored', 'show_on_website' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Dr. Rao K', $doctor->fresh()->name);
        $this->assertNull($doctor->fresh()->bio);
        $this->assertFalse((bool) $doctor->fresh()->show_on_website);

        $admin->post('/branches', ['name' => 'East', 'code' => 'EA', 'address' => '1 Main Road', 'phone' => '0202222222', 'email' => 'east@clinic.test', 'is_active' => 1])->assertSessionHasNoErrors();
        $branch = Branch::where('code', 'EA')->firstOrFail();
        $admin->get("/branches/{$branch->id}/edit")->assertOk();
        $admin->put("/branches/{$branch->id}", ['name' => 'East Wing', 'code' => 'EA', 'address' => '2 Main Road', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('East Wing', $branch->fresh()->name);
        $this->assertSame('2 Main Road', $branch->fresh()->address);
    }

    public function test_the_patient_portal_shows_the_clinic_name_and_phone_from_its_settings(): void
    {
        $org = $this->clinic('Alpha Dental', 'alpha');
        Setting::setMany(['hospital_name' => 'Alpha Dental Studio', 'hospital_phone' => '+91 44 1111 2222'], $org->id);

        $this->get('/alpha/patient/login')->assertOk()->assertSee('Alpha Dental Studio');

        $branch = Branch::query()->withoutGlobalScopes()->where('organization_id', $org->id)->firstOrFail();
        $patient = (new Patient)->forceFill(['uhid' => 'PAT-2026-900002', 'name' => 'Asha Verma', 'gender' => 'female', 'date_of_birth' => '1990-01-01', 'phone' => '9876543210']);
        $patient->organization_id = $org->id;
        $patient->branch_id = $branch->id;
        $patient->save();
        $account = new PatientAccount(['patient_id' => $patient->id, 'password' => bcrypt('secret-pass'), 'is_active' => true, 'must_change_password' => false]);
        $account->organization_id = $org->id;
        $account->save();

        $this->actingAs($account, 'patient')->get('/alpha/patient')->assertOk()->assertSee('Alpha Dental Studio')->assertSee('+91 44 1111 2222');
    }

    public function test_the_portal_falls_back_to_the_first_branch_phone_and_never_shows_the_website_name(): void
    {
        $org = $this->clinic('Beta Physio', 'beta');
        Setting::setMany(['hospital_name' => 'Beta Physio', 'site_name' => 'Old Website Name'], $org->id);

        $brand = new \App\Support\ClinicBrand($org->id);
        $this->assertSame('Beta Physio', $brand->name());
        $this->assertSame('0442222333', $brand->phone());
        $this->get('/beta/patient/login')->assertOk()->assertSee('Beta Physio')->assertDontSee('Old Website Name');
    }

    public function test_the_migration_removes_the_data_and_is_safe_to_run_again(): void
    {
        $migration = $this->migration();
        $this->seed(RolesAndPermissionsSeeder::class);

        $migration->down();   // the six tables come back EMPTY, and so does the permission
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->assertSame(1, DB::table('permissions')->where('name', 'website.manage')->count());
        $migration->down();   // running it twice changes nothing
        $this->assertSame(1, DB::table('permissions')->where('name', 'website.manage')->count());

        $permissionId = DB::table('permissions')->where('name', 'website.manage')->value('id');
        $roleId = DB::table('roles')->where('name', 'admin')->value('id');
        DB::table('role_has_permissions')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        $org = Organization::query()->orderBy('id')->firstOrFail();
        DB::table('website_treatments')->insert(['organization_id' => $org->id, 'slug' => 'x', 'title' => 'X', 'summary' => 'X', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['site_name' => 'A', 'site_tagline' => 'B', 'sitemap_note' => 'keep', 'hospital_name' => 'Keep Clinic'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        $migration->up();

        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertSame(0, DB::table('permissions')->where('name', 'website.manage')->count());
        $this->assertSame(0, DB::table('role_has_permissions')->where('permission_id', $permissionId)->count());
        $this->assertSame(0, DB::table('settings')->where('key', 'site_name')->count());
        $this->assertSame(0, DB::table('settings')->where('key', 'site_tagline')->count());
        $this->assertSame(1, DB::table('settings')->where('key', 'sitemap_note')->count());   // only the exact "site_" prefix goes
        $this->assertSame(1, DB::table('settings')->where('key', 'hospital_name')->count());

        $migration->up();   // already clean: no error
        $this->assertSame(0, DB::table('permissions')->where('name', 'website.manage')->count());
    }
}
