<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Defects found by the end-to-end run: behaviour of a clinic named in the path (yourapp.com/alpha). */
class ClinicPathFixesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['clinic.root_page' => 'coming_soon']);
        $this->org = Organization::create(['name' => 'Alpha Dental', 'max_branches' => 2, 'is_active' => true]);
        $this->org->forceFill(['subdomain' => 'alpha', 'primary_specialty' => 'dental', 'specialty_state' => 'confirmed'])->save();
        $branch = new Branch(['name' => 'Alpha Main', 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $this->org->id;
        $branch->save();
        Setting::setMany(['hospital_name' => 'Alpha Dental'], $this->org->id);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id])->assignRole('admin');
        $this->admin->branches()->sync([$branch->id]);
    }

    public function test_signing_in_at_the_clinic_address_lands_on_that_clinics_dashboard_not_a_doubled_path(): void
    {
        $this->post('/alpha/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('http://localhost/alpha/dashboard');
        $this->assertAuthenticatedAs($this->admin);
        $this->get('/alpha/dashboard')->assertOk();
    }

    public function test_signing_in_at_the_bare_login_still_goes_to_the_dashboard(): void
    {
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('http://localhost/dashboard');
    }

    public function test_a_failed_portal_sign_in_without_a_referer_stays_on_the_clinics_portal_login(): void
    {
        $this->get('/alpha/patient/login')->assertOk();

        $this->post('/alpha/patient/login', ['uhid' => 'NOPE-0001', 'password' => 'whatever'])->assertRedirect('http://localhost/alpha/patient/login')->assertSessionHasErrors('uhid');
    }

    public function test_a_failed_portal_sign_in_returns_to_the_page_it_came_from_and_never_to_another_site(): void
    {
        $this->from('http://localhost/alpha/patient/login')->post('/alpha/patient/login', ['uhid' => 'NOPE-0001', 'password' => 'x'])->assertRedirect('http://localhost/alpha/patient/login');

        $this->withHeaders(['Referer' => 'https://evil.example/phish'])->post('/alpha/patient/login', ['uhid' => 'NOPE-0002', 'password' => 'x'])->assertRedirect('http://localhost/alpha/patient/login');
    }
}
