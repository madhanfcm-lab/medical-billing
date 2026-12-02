<?php

namespace Tests\Feature;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Models\Organization;
use App\Models\User;
use App\Services\SpecialtyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsRawRows;
use Tests\TestCase;

/** The super admin's specialty screens: manage per clinic, the review list and its three actions, creating a clinic with a specialty. */
class SpecialtyAdminTest extends TestCase
{
    use InsertsRawRows, RefreshDatabase;

    private User $platform;

    private User $clinicAdmin;

    private User $rita;

    private Organization $pending;

    private Organization $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->platform = User::factory()->create(['is_super_admin' => true, 'organization_id' => null]);
        $this->clinicAdmin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->pending = $this->pendingClinic('Pending Clinic');
        $this->other = $this->pendingClinic('Other Pending Clinic');
    }

    /** A clinic in use, classified exactly as the backfill would: General Medicine suggested, Dental kept, pending review. */
    private function pendingClinic(string $name): Organization
    {
        $o = Organization::create(['name' => $name, 'max_branches' => 1, 'is_active' => true]);
        $this->rawRow('patients', $o->id);
        DB::table('organizations')->where('id', $o->id)->update(['primary_specialty' => 'general_medicine', 'specialty_state' => 'pending_review']);
        foreach (['general_medicine', 'dental'] as $s) {
            DB::table('organization_specialties')->insert(['organization_id' => $o->id, 'specialty' => $s, 'is_enabled' => true, 'source' => 'backfill_unreviewed', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $o;
    }

    private function review(Organization $o, array $data)
    {
        return $this->actingAs($this->platform)->post(route('platform.organizations.specialty-review.store', $o), $data);
    }

    private function enabled(Organization $o): array
    {
        return DB::table('organization_specialties')->where('organization_id', $o->id)->where('is_enabled', true)->orderBy('specialty')->pluck('specialty')->all();
    }

    // ---- permissions ----------------------------------------------------------------------------------------------

    public function test_every_platform_specialty_route_is_for_the_platform_owner_only(): void
    {
        $routes = [
            ['get', route('platform.specialties.review')], ['get', route('platform.organizations.specialties.edit', $this->pending)],
            ['put', route('platform.organizations.specialties.update', $this->pending)], ['post', route('platform.organizations.specialty-review.store', $this->pending)],
            ['get', route('platform.organizations.setup', $this->pending)], ['post', route('platform.organizations.setup.store', $this->pending)],
        ];
        foreach ($routes as [$method, $url]) {
            foreach ([$this->clinicAdmin, $this->rita] as $who) {
                $this->actingAs($who)->{$method}($url)->assertForbidden();
            }
            auth()->logout();
            $this->{$method}($url)->assertRedirect(route('login'));
        }
        $this->assertSame('pending_review', $this->pending->fresh()->specialty_state);
    }

    // ---- the review list -------------------------------------------------------------------------------------------

    public function test_the_review_list_shows_pending_clinics_with_their_evidence(): void
    {
        $this->rawRow('doctors', $this->pending->id, ['specialization' => 'Physiotherapist']);
        $confirmed = Organization::create(['name' => 'Settled Clinic', 'max_branches' => 1, 'is_active' => true]);
        DB::table('organizations')->where('id', $confirmed->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'ent']);

        $this->actingAs($this->platform)->get(route('platform.specialties.review'))->assertOk()
            ->assertSee('Pending Clinic')->assertSee('Other Pending Clinic')->assertDontSee('Settled Clinic')
            ->assertSee('Dental records')->assertSee('Confirm General Medicine and keep Dental')->assertSee('Confirm and disable Dental')
            ->assertSee('Physiotherapy');   // the doctor's specialization hint
    }

    public function test_the_review_list_is_empty_when_nothing_is_pending(): void
    {
        DB::table('organizations')->update(['specialty_state' => 'confirmed']);
        $this->actingAs($this->platform)->get(route('platform.specialties.review'))->assertOk()->assertSee('No clinic is waiting for a specialty review.');
    }

    public function test_the_banner_counts_clinics_needing_review_and_goes_away(): void
    {
        $this->actingAs($this->platform)->get(route('platform.organizations.index'))->assertOk()->assertSee('2 clinics need specialty review');

        $this->review($this->pending, ['action' => 'keep_dental'])->assertRedirect(route('platform.specialties.review'));
        $this->actingAs($this->platform)->get(route('platform.organizations.index'))->assertSee('1 clinic needs specialty review');

        $this->review($this->other, ['action' => 'keep_dental']);
        $this->actingAs($this->platform)->get(route('platform.organizations.index'))->assertDontSee('specialty-review-banner');
        $this->assertSame(0, app(SpecialtyService::class)->pendingReviewCount());
    }

    // ---- the three review actions ----------------------------------------------------------------------------------

    public function test_confirm_general_medicine_and_keep_dental(): void
    {
        $this->review($this->pending, ['action' => 'keep_dental'])->assertSessionHasNoErrors();

        $o = $this->pending->fresh();
        $this->assertSame('confirmed', $o->specialty_state);
        $this->assertSame('general_medicine', $o->primary_specialty);
        $this->assertSame(['dental', 'general_medicine'], $this->enabled($o));
        $this->assertDatabaseHas('platform_activity', ['event' => 'specialties_changed', 'organization_id' => $o->id]);
        // the other clinic is untouched
        $this->assertSame('pending_review', $this->other->fresh()->specialty_state);
    }

    public function test_confirm_and_disable_dental_works_when_there_are_no_dental_records(): void
    {
        $this->review($this->pending, ['action' => 'disable_dental'])->assertSessionHasNoErrors();

        $o = $this->pending->fresh();
        $this->assertSame('confirmed', $o->specialty_state);
        $this->assertSame(['general_medicine'], $this->enabled($o));
        $this->assertFalse((new SpecialtyService)->allows($o, 'dental'), 'now confirmed without Dental: hidden');
    }

    public function test_disabling_dental_is_refused_when_any_dental_record_exists(): void
    {
        $this->rawRow('dental_notes', $this->pending->id);
        $this->rawRow('dental_findings', $this->pending->id, ['tooth' => '11', 'condition' => 'caries', 'voided_at' => now()->toDateTimeString(), 'void_reason' => 'x']);

        $this->review($this->pending, ['action' => 'disable_dental'])->assertSessionHasErrors('specialties');
        $this->assertStringContainsString('2 dental records', session('errors')->first('specialties'));

        $o = $this->pending->fresh();
        $this->assertSame('pending_review', $o->specialty_state, 'a refused action changes nothing');
        $this->assertSame(['dental', 'general_medicine'], $this->enabled($o));
        $this->assertSame(2, DB::table('dental_notes')->count() + DB::table('dental_findings')->count());

        // the page tells the owner why (disabled button, count shown)
        $this->actingAs($this->platform)->get(route('platform.specialties.review'))->assertSee('Dental cannot be disabled while any dental record exists (2 found).');
    }

    public function test_choose_another_specialty(): void
    {
        $this->review($this->pending, ['action' => 'other', 'specialty' => 'physiotherapy'])->assertSessionHasNoErrors();

        $o = $this->pending->fresh();
        $this->assertSame('confirmed', $o->specialty_state);
        $this->assertSame('physiotherapy', $o->primary_specialty);
        $this->assertSame(['dental', 'general_medicine', 'physiotherapy'], $this->enabled($o), 'Dental is only removed when the owner says so');
    }

    public function test_choose_another_specialty_and_disable_dental(): void
    {
        $this->review($this->pending, ['action' => 'other', 'specialty' => 'eye_care', 'disable_dental' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['eye_care', 'general_medicine'], $this->enabled($this->pending->fresh()));

        $this->rawRow('dental_plans', $this->other->id);
        $this->review($this->other, ['action' => 'other', 'specialty' => 'eye_care', 'disable_dental' => 1])->assertSessionHasErrors('specialties');
        $this->assertSame('pending_review', $this->other->fresh()->specialty_state);
    }

    public function test_review_actions_are_validated_and_only_apply_to_pending_clinics(): void
    {
        $this->review($this->pending, [])->assertSessionHasErrors('action');
        $this->review($this->pending, ['action' => 'explode'])->assertSessionHasErrors('action');
        $this->review($this->pending, ['action' => 'other'])->assertSessionHasErrors('specialty');
        $this->review($this->pending, ['action' => 'other', 'specialty' => 'astrology'])->assertSessionHasErrors('specialty');

        $this->review($this->pending, ['action' => 'keep_dental']);
        $this->review($this->pending, ['action' => 'disable_dental'])->assertSessionHasErrors('action');   // already confirmed
        $this->assertSame(['dental', 'general_medicine'], $this->enabled($this->pending->fresh()));
    }

    // ---- manage one clinic's specialties -----------------------------------------------------------------------------

    public function test_the_manage_screen_shows_every_specialty_with_its_honest_label(): void
    {
        $this->actingAs($this->platform)->get(route('platform.organizations.specialties.edit', $this->pending))->assertOk()
            ->assertSee('Full module')->assertSee('Structured template + tracker')->assertSee('Basic template (extensible)')
            ->assertSee('Needs review')->assertSee('Physiotherapy')->assertSee('Gynaecology');
    }

    public function test_the_owner_can_enable_and_disable_specialties_and_it_confirms_the_clinic(): void
    {
        $this->actingAs($this->platform)->put(route('platform.organizations.specialties.update', $this->pending), [
            'specialties' => ['dental', 'physiotherapy', 'ent'], 'primary_specialty' => 'physiotherapy',
        ])->assertRedirect(route('platform.organizations.specialties.edit', $this->pending))->assertSessionHasNoErrors();

        $o = $this->pending->fresh();
        $this->assertSame('confirmed', $o->specialty_state);
        $this->assertSame('physiotherapy', $o->primary_specialty);
        $this->assertSame(['dental', 'ent', 'physiotherapy'], $this->enabled($o));
        $this->assertSame(0, (int) DB::table('organization_specialties')->where('organization_id', $o->id)->where('specialty', 'general_medicine')->value('is_enabled'), 'switched off, row kept');
        $this->assertSame('pending_review', $this->other->fresh()->specialty_state, 'another clinic is untouched');

        // switching back on re-uses the row
        $this->actingAs($this->platform)->put(route('platform.organizations.specialties.update', $this->pending), [
            'specialties' => ['dental', 'general_medicine'], 'primary_specialty' => 'general_medicine',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['dental', 'general_medicine'], $this->enabled($this->pending->fresh()));
        $this->assertSame(1, DB::table('organization_specialties')->where('organization_id', $o->id)->where('specialty', 'general_medicine')->count());
    }

    public function test_the_manage_screen_validates_and_refuses_to_orphan_dental_records(): void
    {
        $url = route('platform.organizations.specialties.update', $this->pending);
        $put = fn (array $d) => $this->actingAs($this->platform)->put($url, $d);

        $put([])->assertSessionHasErrors(['specialties', 'primary_specialty']);
        $put(['specialties' => ['astrology'], 'primary_specialty' => 'dental'])->assertSessionHasErrors('specialties.0');
        $put(['specialties' => ['dental'], 'primary_specialty' => 'ent'])->assertSessionHasErrors('primary_specialty');   // main must be enabled

        $this->rawRow('dental_plans', $this->pending->id);
        $put(['specialties' => ['general_medicine'], 'primary_specialty' => 'general_medicine'])->assertSessionHasErrors('specialties');
        $this->assertStringContainsString('1 dental records', session('errors')->first('specialties'));

        $o = $this->pending->fresh();
        $this->assertSame('pending_review', $o->specialty_state);
        $this->assertSame(['dental', 'general_medicine'], $this->enabled($o));
    }

    // ---- creating a clinic with a specialty --------------------------------------------------------------------------

    private function newClinic(array $extra = [])
    {
        return $this->actingAs($this->platform)->post(route('platform.organizations.store'), $extra + [
            'clinic_name' => 'Fresh Clinic', 'admin_name' => 'Boss', 'email' => 'boss@fresh.test', 'max_branches' => 1,
        ]);
    }

    public function test_the_create_form_offers_the_specialty_choice(): void
    {
        $this->actingAs($this->platform)->get(route('platform.organizations.create'))->assertOk()
            ->assertSee('Main specialty')->assertSee('Decide later')->assertSee('Physiotherapy')->assertSee('Custom');
    }

    public function test_a_clinic_created_with_a_specialty_is_confirmed_and_gets_presets(): void
    {
        $spy = new class implements AppliesSpecialtyPresets
        {
            public array $calls = [];

            public function apply(Organization $organization, Specialty $specialty): void
            {
                $this->calls[] = [$organization->name, $specialty->value];
            }
        };
        $this->app->instance(AppliesSpecialtyPresets::class, $spy);

        $this->newClinic(['specialty' => 'dermatology'])->assertSessionHasNoErrors();

        $o = Organization::where('name', 'Fresh Clinic')->firstOrFail();
        $this->assertSame('confirmed', $o->specialty_state);
        $this->assertSame('dermatology', $o->primary_specialty);
        $this->assertSame(['dermatology'], $this->enabled($o));
        $this->assertSame([['Fresh Clinic', 'dermatology']], $spy->calls);
        $this->assertFalse((new SpecialtyService)->allows($o, 'dental'), 'confirmed without Dental: it is hidden from the start');
    }

    public function test_a_clinic_created_without_a_specialty_stays_unconfigured_and_keeps_dental(): void
    {
        $this->newClinic()->assertSessionHasNoErrors();

        $o = Organization::where('name', 'Fresh Clinic')->firstOrFail();
        $this->assertSame('unconfigured', $o->specialtyState());
        $this->assertNull($o->primary_specialty);
        $this->assertSame([], $this->enabled($o));
        $this->assertTrue((new SpecialtyService)->allows($o, 'dental'));
    }

    public function test_an_unknown_specialty_is_rejected_when_creating_a_clinic(): void
    {
        $this->newClinic(['specialty' => 'astrology'])->assertSessionHasErrors('specialty');
        $this->assertNull(Organization::where('name', 'Fresh Clinic')->first());
    }

    public function test_the_edit_screen_links_to_the_specialty_screen(): void
    {
        $this->actingAs($this->platform)->get(route('platform.organizations.edit', $this->pending))->assertOk()
            ->assertSee('Manage specialties')->assertSee('Needs review')->assertSee(route('platform.organizations.specialties.edit', $this->pending), false);
    }

    // ---- apply starter data -----------------------------------------------------------------------------------------

    public function test_the_platform_owner_can_apply_dental_starter_data_to_an_existing_clinic_and_repeat_it_safely(): void
    {
        $this->app->bind(AppliesSpecialtyPresets::class, \App\Services\SpecialtyPresetApplier::class);
        $count = fn (string $t) => DB::table($t)->where('organization_id', $this->other->id)->count();

        $this->actingAs($this->platform)->get(route('platform.organizations.specialties.edit', $this->other))->assertOk()->assertSee('Apply starter data');
        $this->actingAs($this->platform)->post(route('platform.organizations.specialties.apply-preset', $this->other), ['specialty' => 'dental'])
            ->assertRedirect(route('platform.organizations.specialties.edit', $this->other))->assertSessionHas('success');

        $departments = $count('departments');
        $services = $count('services');
        $this->assertGreaterThanOrEqual(5, $departments);
        $this->assertGreaterThan(0, $services);
        $this->assertSame(0, DB::table('departments')->where('organization_id', $this->pending->id)->count());   // other clinic untouched
        $this->assertDatabaseHas('platform_activity', ['event' => 'specialty.preset_applied', 'organization_id' => $this->other->id]);

        $this->actingAs($this->platform)->post(route('platform.organizations.specialties.apply-preset', $this->other), ['specialty' => 'dental']);
        $this->assertSame($departments, $count('departments'));
        $this->assertSame($services, $count('services'));
    }

    public function test_apply_starter_data_is_for_the_platform_owner_only_and_rejects_an_unknown_specialty(): void
    {
        $url = route('platform.organizations.specialties.apply-preset', $this->other);
        $this->actingAs($this->clinicAdmin)->post($url, ['specialty' => 'dental'])->assertForbidden();
        $this->assertSame(0, DB::table('departments')->where('organization_id', $this->other->id)->count());
        $this->actingAs($this->platform)->post($url, ['specialty' => 'nonsense'])->assertStatus(422);
    }
}
