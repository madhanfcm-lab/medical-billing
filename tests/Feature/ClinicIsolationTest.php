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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Two clinics on one database: sign-in branding, branch access and the patient portal never cross between them (kept from the website stage-1 fixes). */
class ClinicIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;

    private Organization $b;

    private Branch $branchA;

    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['clinic.root_page' => 'coming_soon', 'app.name' => 'Clinic Platform']);
        [$this->a, $this->branchA] = $this->clinic('Alpha Dental', 'alpha');
        [$this->b, $this->branchB] = $this->clinic('Beta Dental', 'beta');
    }

    private function clinic(string $name, string $slug): array
    {
        $org = Organization::create(['name' => $name, 'max_branches' => 2, 'is_active' => true]);
        $org->forceFill(['subdomain' => $slug, 'primary_specialty' => 'dental', 'specialty_state' => 'confirmed'])->save();
        $branch = new Branch(['name' => "{$name} Main", 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $org->id;
        $branch->save();

        return [$org, $branch];
    }

    private function staff(Organization $org, Branch $branch, string $role = 'admin'): User
    {
        $u = User::factory()->create(['organization_id' => $org->id])->assignRole($role);
        $u->branches()->sync([$branch->id]);

        return $u;
    }

    public function test_a_clinic_with_no_stored_name_shows_its_own_organization_name(): void
    {
        $this->get('/beta/patient/login')->assertOk()->assertSee('Beta Dental')->assertDontSee('Alpha Dental');
    }

    public function test_the_portal_sign_in_shows_the_address_clinics_brand_not_another_clinics(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logos/a.png', 'AAA-LOGO');
        Storage::disk('public')->put('logos/b.png', 'BBB-LOGO');
        Setting::setMany(['hospital_name' => 'Alpha Dental', 'hospital_logo' => 'logos/a.png', 'brand_accent' => '#112233'], $this->a->id);
        Setting::setMany(['hospital_name' => 'Beta Dental', 'hospital_logo' => 'logos/b.png', 'brand_accent' => '#AA3355'], $this->b->id);
        $staffA = $this->staff($this->a, $this->branchA);

        $html = $this->actingAs($staffA)->get('/beta/patient/login')->assertOk()->getContent();
        $this->assertStringContainsString('Beta Dental', $html);
        $this->assertStringNotContainsString('Alpha Dental', $html);
        $this->assertStringContainsString('brand/logo?v='.substr(md5('logos/b.png'), 0, 8), $html);
        $this->assertStringNotContainsString(substr(md5('logos/a.png'), 0, 8), $html);
        $this->assertStringContainsStringIgnoringCase('#AA3355', $html);
        $this->assertStringNotContainsStringIgnoringCase('#112233', $html);

        $this->assertSame('BBB-LOGO', file_get_contents($this->actingAs($staffA)->get('/beta/brand/logo')->assertOk()->baseResponse->getFile()->getPathname()));
    }

    public function test_a_stray_branch_user_row_to_another_clinic_grants_no_access(): void
    {
        $nurse = $this->staff($this->a, $this->branchA, 'receptionist');
        \DB::table('branch_user')->insert(['user_id' => $nurse->id, 'branch_id' => $this->branchB->id]);

        $ids = $nurse->fresh()->accessibleBranches()->pluck('id')->all();
        $this->assertSame([$this->branchA->id], $ids);

        $this->actingAs($nurse)->post('/branch/switch', ['branch' => $this->branchB->id])->assertForbidden();
        // even with the other clinic's branch id forced into the session, the request resolves to the user's own clinic
        $request = \Illuminate\Http\Request::create('/dashboard');
        $request->setUserResolver(fn () => $nurse->fresh());
        $request->setLaravelSession(app('session.store'));
        $request->session()->put(\App\Http\Middleware\ResolveBranch::SESSION_KEY, $this->branchB->id);
        app(\App\Http\Middleware\ResolveBranch::class)->handle($request, fn () => response('ok'));
        $current = app(\App\Support\CurrentBranch::class);
        $this->assertSame($this->a->id, $current->filterOrganizationId());
        $this->assertSame($this->branchA->id, $current->model()->id);
        $current->clear();

        $admin = $this->staff($this->a, $this->branchA);
        $this->assertSame([$this->branchA->id], $admin->accessibleBranches()->pluck('id')->all());
    }

    public function test_the_branch_limit_still_holds_for_sequential_saves(): void
    {
        $admin = $this->staff($this->a, $this->branchA);   // plan: 2 active branches, 1 in use

        $this->actingAs($admin)->post('/branches', ['name' => 'Second', 'code' => 'S2', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/branches', ['name' => 'Third', 'code' => 'S3', 'is_active' => 1])->assertSessionHasErrors('name');
        $this->assertSame(2, $this->a->fresh()->activeBranchCount());

        $this->post('/branches', ['name' => 'Third inactive', 'code' => 'S4'])->assertSessionHasNoErrors();   // inactive branches are not limited
        $this->assertSame(3, Branch::query()->withoutGlobalScopes()->where('organization_id', $this->a->id)->count());
    }

    public function test_a_patient_signed_in_at_one_clinic_is_signed_out_on_another_clinics_portal(): void
    {
        $patient = (new Patient)->forceFill(['uhid' => 'PAT-2026-900001', 'name' => 'Asha Verma', 'gender' => 'female', 'date_of_birth' => '1990-01-01', 'phone' => '9876543210']);
        $patient->organization_id = $this->a->id;
        $patient->branch_id = $this->branchA->id;
        $patient->save();
        $account = new PatientAccount(['patient_id' => $patient->id, 'password' => bcrypt('secret-pass'), 'is_active' => true, 'must_change_password' => false]);
        $account->organization_id = $this->a->id;
        $account->save();

        $this->actingAs($account, 'patient')->get('/alpha/patient')->assertOk();

        $this->get('/beta/patient')->assertRedirect(url('/beta/patient/login'));
        $this->assertGuest('patient');

        $this->get('/alpha/patient')->assertRedirect(url('/alpha/patient/login'));   // signed out everywhere until they sign in again
    }

    public function test_an_ampersand_in_the_clinic_name_is_escaped_once_on_the_sign_in_title(): void
    {
        Setting::setMany(['hospital_name' => 'Smile Dental & Family Clinic'], $this->a->id);

        $html = $this->get('/alpha/login')->assertOk()->getContent();

        $this->assertStringContainsString('Smile Dental &amp; Family Clinic</title>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_the_text_wordmark_is_one_line_and_cut_with_an_ellipsis(): void
    {
        $css = file_get_contents(public_path('css/site.css'));

        $this->assertMatchesRegularExpression('/\.logo-wordmark\s*\{[^}]*white-space:\s*nowrap[^}]*text-overflow:\s*ellipsis/', $css);
    }

    public function test_the_invoice_and_search_scripts_write_their_messages_into_the_page(): void
    {
        $invoice = file_get_contents(public_path('js/invoice-form.js'));
        $app = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString("closest('.d-flex').next('.invalid-feedback')", $invoice);   // the payment message sits after the row of field and buttons
        $this->assertStringContainsString('js-disc-note', $invoice);                                  // the item-discount message is written into the page (novalidate form)
        $this->assertStringContainsString('seeded += e.key', $app);                                   // keys typed before the pop-up opens are appended, not replaced
    }
}
