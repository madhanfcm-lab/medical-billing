<?php

namespace Tests\Feature;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Http\Middleware\EnsureSpecialty;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Providers\SpecialtyServiceProvider;
use App\Services\NoSpecialtyPresets;
use App\Services\SpecialtyService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InsertsRawRows;
use Tests\TestCase;

/** PLAN 5 and 5.1: specialty modules are gated on the server (web, menu, button); unreviewed clinics keep Dental. */
class SpecialtyGatingTest extends TestCase
{
    use InsertsRawRows, RefreshDatabase;

    private const BUTTON = 'class="btn btn-outline-primary btn-lg"><i class="bi bi-emoji-smile me-1"></i>Dental';

    private Organization $a;

    private Organization $b;

    private User $adminA;

    private User $adminB;

    private User $rita;

    private User $doctorUser;

    private Patient $patientA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->a = Organization::query()->firstOrFail();
        $this->b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $this->b->id;
        $branchB->save();

        $this->adminA = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->doctorUser = User::factory()->create()->assignRole('doctor');
        $this->adminB = User::factory()->create(['organization_id' => $this->b->id])->assignRole('admin');
        $this->adminB->branches()->attach($branchB->id);
        $this->patientA = Patient::factory()->create(['name' => 'Asha Verma']);
    }

    /** Put clinic A into a state, the way the super admin screens do. */
    private function setA(string $state, ?string $primary, array $enabled): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->a->id)->delete();
        DB::table('organizations')->where('id', $this->a->id)->update(['specialty_state' => $state, 'primary_specialty' => $primary]);
        foreach ($enabled as $specialty => $on) {
            DB::table('organization_specialties')->insert(['organization_id' => $this->a->id, 'specialty' => $specialty, 'is_enabled' => $on, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function dentalUrls(): array
    {
        return ['/dental/plans', "/patients/{$this->patientA->id}/dental"];
    }

    private function assertDentalReachable(User $who): void
    {
        $this->actingAs($who)->get('/dental/plans')->assertOk();
        if (! $who->hasRole('doctor')) {   // a doctor only reaches patients they have treated (DentalPlanPolicy)
            $this->actingAs($who)->get("/patients/{$this->patientA->id}/dental")->assertOk();
            $this->actingAs($who)->get(route('patients.show', $this->patientA))->assertSee(self::BUTTON, false);
        }
        $this->actingAs($who)->get(route('dashboard'))->assertSee('Dental plans');
    }

    private function assertDentalHidden(User $who): void
    {
        foreach ($this->dentalUrls() as $url) {
            $this->actingAs($who)->get($url)->assertNotFound();
        }
        $this->actingAs($who)->post("/patients/{$this->patientA->id}/dental/findings", ['tooth' => '11', 'condition' => 'caries'])->assertNotFound();
        $this->actingAs($who)->post("/patients/{$this->patientA->id}/dental/bill")->assertNotFound();
        if (! $who->hasRole('doctor')) {
            $this->actingAs($who)->get(route('patients.show', $this->patientA))->assertOk()->assertDontSee(self::BUTTON, false);
        }
        $this->actingAs($who)->get(route('dashboard'))->assertOk()->assertDontSee('Dental plans');
    }

    // ---- the gating rule -----------------------------------------------------------------------------------------

    public function test_a_clinic_with_no_specialty_chosen_still_has_dental_for_every_role(): void
    {
        $this->assertSame('unconfigured', $this->a->fresh()->specialtyState());
        foreach ([$this->adminA, $this->rita, $this->doctorUser] as $who) {
            $this->assertDentalReachable($who);
        }
    }

    public function test_a_clinic_created_without_a_state_behaves_as_unconfigured(): void
    {
        $this->setA('unconfigured', null, []);
        DB::table('organizations')->where('id', $this->a->id)->update(['specialty_state' => null]);
        $this->assertDentalReachable($this->adminA);
    }

    public function test_pending_review_keeps_dental_even_if_its_row_is_missing_or_off(): void
    {
        foreach ([['general_medicine' => true, 'dental' => true], ['general_medicine' => true], ['general_medicine' => true, 'dental' => false]] as $rows) {
            $this->setA('pending_review', 'general_medicine', $rows);
            $this->assertDentalReachable($this->adminA);
        }
    }

    public function test_confirmed_with_dental_enabled_has_dental(): void
    {
        $this->setA('confirmed', 'dental', ['dental' => true]);
        $this->assertDentalReachable($this->adminA);
        $this->assertDentalReachable($this->doctorUser);
    }

    public function test_confirmed_without_dental_hides_it_everywhere_but_keeps_the_records(): void
    {
        $finding = $this->rawRow('dental_findings', $this->a->id, ['patient_id' => $this->patientA->id, 'tooth' => '11', 'condition' => 'caries']);
        $this->setA('confirmed', 'general_medicine', ['general_medicine' => true]);

        foreach ([$this->adminA, $this->rita, $this->doctorUser] as $who) {
            $this->assertDentalHidden($who);
        }
        $this->assertDatabaseHas('dental_findings', ['id' => $finding]);
    }

    public function test_confirmed_with_a_disabled_dental_row_hides_it(): void
    {
        $this->setA('confirmed', 'general_medicine', ['general_medicine' => true, 'dental' => false]);
        $this->assertDentalHidden($this->adminA);
    }

    public function test_one_clinics_choice_never_affects_another(): void
    {
        $this->setA('confirmed', 'general_medicine', ['general_medicine' => true]);
        $this->assertDentalHidden($this->adminA);

        // clinic B has never chosen anything: it keeps Dental
        $this->actingAs($this->adminB)->get('/dental/plans')->assertOk();
        $this->actingAs($this->adminB)->get('/dashboard')->assertSee('Dental plans');

        // and confirming B with Dental does not give A its Dental back
        DB::table('organizations')->where('id', $this->b->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'dental']);
        DB::table('organization_specialties')->insert(['organization_id' => $this->b->id, 'specialty' => 'dental', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->adminB)->get('/dental/plans')->assertOk();
        $this->actingAs($this->adminA)->get('/dental/plans')->assertNotFound();
    }

    public function test_the_service_rule_for_legacy_and_new_modules(): void
    {
        $s = new SpecialtyService;
        // a NEW module (not legacy) is gated normally, whatever the state
        foreach (['unconfigured', 'pending_review'] as $state) {
            $this->setA($state, null, []);
            $this->assertTrue($s->allows($this->a->fresh(), Specialty::Dental));
            $this->assertFalse($s->allows($this->a->fresh(), Specialty::Physiotherapy), 'new modules need to be enabled');
        }
        $this->setA('confirmed', 'physiotherapy', ['physiotherapy' => true]);
        $s = new SpecialtyService;
        $this->assertTrue($s->allows($this->a->fresh(), 'physiotherapy'));
        $this->assertFalse($s->allows($this->a->fresh(), 'dental'));
        $this->assertTrue($s->allows(null, 'dental'), 'scripts with no clinic keep the legacy module');
        $this->assertFalse($s->allows(null, 'physiotherapy'));
    }

    public function test_the_middleware_hides_a_new_module_and_rejects_unknown_ones(): void
    {
        Route::middleware(['web', 'auth', 'active', 'branch', EnsureSpecialty::class.':physiotherapy'])->get('/_probe/physio', fn () => 'physio ok');
        Route::middleware(['web', 'auth', 'active', 'branch', EnsureSpecialty::class.':astrology'])->get('/_probe/astro', fn () => 'astro');

        $this->actingAs($this->adminA)->get('/_probe/physio')->assertNotFound();
        $this->actingAs($this->adminA)->get('/_probe/astro')->assertNotFound();

        $this->setA('confirmed', 'physiotherapy', ['physiotherapy' => true]);
        $this->actingAs($this->adminA)->get('/_probe/physio')->assertOk()->assertSee('physio ok');
        $this->actingAs($this->adminB)->get('/_probe/physio')->assertNotFound();
    }

    public function test_the_blade_directive_follows_the_same_rule(): void
    {
        $this->app->register(SpecialtyServiceProvider::class);
        $current = app(CurrentBranch::class);
        $branch = Branch::query()->withoutGlobalScopes()->where('organization_id', $this->a->id)->firstOrFail();
        $current->set($branch, $branch);
        try {
            $render = fn () => trim(Blade::render("@specialty('dental') D @endspecialty @unlessspecialty('dental') N @endspecialty"));
            $this->assertSame('D', preg_replace('/\s+/', '', $render()));
            $this->setA('confirmed', 'general_medicine', ['general_medicine' => true]);
            $this->assertSame('N', preg_replace('/\s+/', '', $render()));
        } finally {
            $current->clear();
        }
    }

    public function test_the_default_preset_binding_does_nothing_and_can_be_replaced(): void
    {
        $this->app->register(SpecialtyServiceProvider::class);
        // The application binds the real applier (AppServiceProvider); the provider's own default is only a fallback.
        $this->assertInstanceOf(\App\Services\SpecialtyPresetApplier::class, app(AppliesSpecialtyPresets::class));
        $applier = app(NoSpecialtyPresets::class);
        $applier->apply($this->a, Specialty::Dental);
        $this->assertSame(0, DB::table('services')->where('organization_id', $this->a->id)->count());
    }

    // ---- the clinic admin's read-only screen --------------------------------------------------------------------

    public function test_a_clinic_admin_sees_their_specialties_read_only(): void
    {
        $this->setA('confirmed', 'physiotherapy', ['physiotherapy' => true, 'dental' => true]);

        $this->actingAs($this->adminA)->get(route('specialties.index'))->assertOk()
            ->assertSee('Physiotherapy')->assertSee('Dental')->assertSee('Structured template + tracker')
            ->assertDontSee('Eye care')->assertSee('Only the platform owner can change them');
        $this->actingAs($this->adminA)->get('/dashboard')->assertSee('Specialties');

        // read only: no way to change it from the clinic side
        $this->actingAs($this->adminA)->put(route('platform.organizations.specialties.update', $this->a), ['specialties' => ['ent'], 'primary_specialty' => 'ent'])->assertForbidden();
        $this->assertSame('physiotherapy', $this->a->fresh()->primary_specialty);

        // clinic B sees only its own
        $this->actingAs($this->adminB)->get(route('specialties.index'))->assertOk()->assertDontSee('Structured template + tracker');
    }

    public function test_only_the_clinic_admin_may_open_the_specialties_screen(): void
    {
        $this->actingAs($this->rita)->get(route('specialties.index'))->assertForbidden();
        $this->actingAs($this->doctorUser)->get(route('specialties.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('specialties.index'))->assertRedirect(route('login'));
    }
}
