<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A doctor can be linked to the specialties they practise, so "start consultation" opens the right form in a multi-specialty clinic. */
class DoctorSpecialtyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $rita;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::query()->firstOrFail();
        $this->enable(['general_medicine', 'eye_care', 'dermatology'], 'general_medicine');
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
    }

    private function enable(array $specialties, string $primary): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->org->id)->delete();
        foreach ($specialties as $s) {
            DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => $s, 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('organizations')->where('id', $this->org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => $primary]);
        $forget = new \ReflectionMethod(\App\Services\SpecialtyService::class, 'forget');   // the cached "which specialties" answer must be dropped after raw edits
        $forget->invoke(app(\App\Services\SpecialtyService::class), Organization::query()->findOrFail($this->org->id));
    }

    private function doctor(array $specialties = [], string $name = 'Dr. Test'): array
    {
        $user = User::factory()->create()->assignRole('doctor');
        $dr = Doctor::factory()->create(['user_id' => $user->id, 'name' => $name]);
        $dr->syncSpecialties($specialties);

        return [$user, $dr];
    }

    /** Book, check in and start: returns where the doctor lands. */
    private function startFor(User $user, Doctor $dr): string
    {
        $patient = Patient::factory()->create();
        $this->actingAs($this->rita)->post('/appointments', ['patient_id' => $patient->id, 'doctor_id' => $dr->id, 'appointment_date' => today()->toDateString(), 'appointment_time' => '23:30', 'duration_minutes' => 15, 'reason' => 'Check'])->assertSessionHasNoErrors();
        $a = Appointment::latest('id')->firstOrFail();
        $this->actingAs($this->rita)->post("/appointments/{$a->id}/check-in");

        return $this->actingAs($user)->post("/appointments/{$a->id}/start-consultation")->assertRedirect()->headers->get('Location');
    }

    public function test_the_doctors_own_specialty_opens_straight_away(): void
    {
        [$user, $dr] = $this->doctor(['dermatology'], 'Dr. Skin');
        $this->assertStringEndsWith('/consultations/dermatology', $this->startFor($user, $dr));
        [$user2, $dr2] = $this->doctor(['eye_care'], 'Dr. Eye');
        $this->assertStringEndsWith('/consultations/eye_care', $this->startFor($user2, $dr2));
    }

    public function test_a_doctor_with_no_specialty_set_behaves_exactly_as_before(): void
    {
        [$user, $dr] = $this->doctor([], 'Dr. Any');
        $this->assertStringEndsWith('/consultations/general_medicine', $this->startFor($user, $dr));   // the clinic's primary
        $this->enable(['eye_care', 'dermatology'], 'eye_care');
        $this->assertStringEndsWith('/consultations/eye_care', $this->startFor($user, $dr));
    }

    public function test_a_doctor_with_two_specialties_gets_the_primary_if_it_is_theirs_else_is_asked(): void
    {
        [$user, $dr] = $this->doctor(['general_medicine', 'dermatology']);
        $this->assertStringEndsWith('/consultations/general_medicine', $this->startFor($user, $dr));
        [$user2, $dr2] = $this->doctor(['eye_care', 'dermatology']);
        $this->assertStringContainsString('#consultation-panel', $this->startFor($user2, $dr2), 'two of their own and neither is the primary: the doctor chooses');
    }

    public function test_the_form_shows_specialties_only_in_a_clinic_with_several_and_saves_them(): void
    {
        $dr = Doctor::factory()->create(['user_id' => null]);
        $this->actingAs($this->admin)->get("/doctors/{$dr->id}/edit")->assertOk()->assertSee('Specialties this doctor practises')->assertSee('Eye care');

        $payload = fn (array $sp) => ['name' => $dr->name, 'consultation_fee' => 300, 'is_active' => 1, 'specialties_present' => 1, 'specialties' => $sp];
        $this->actingAs($this->admin)->put("/doctors/{$dr->id}", $payload(['eye_care', 'dermatology']))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['eye_care', 'dermatology'], $dr->fresh()->specialtyKeys());
        $this->actingAs($this->admin)->put("/doctors/{$dr->id}", $payload(['eye_care']))->assertSessionHasNoErrors();
        $this->assertSame(['eye_care'], $dr->fresh()->specialtyKeys());
        $this->actingAs($this->admin)->put("/doctors/{$dr->id}", $payload([]))->assertSessionHasNoErrors();   // all unticked: asked each time
        $this->assertSame([], $dr->fresh()->specialtyKeys());

        $this->enable(['general_medicine'], 'general_medicine');
        $this->actingAs($this->admin)->get("/doctors/{$dr->id}/edit")->assertOk()->assertDontSee('Specialties this doctor practises');
    }

    public function test_only_enabled_specialties_can_be_chosen_and_an_api_style_update_changes_nothing(): void
    {
        $dr = Doctor::factory()->create(['user_id' => null]);
        $dr->syncSpecialties(['eye_care']);
        $base = ['name' => $dr->name, 'consultation_fee' => 300, 'is_active' => 1];
        $this->actingAs($this->admin)->put("/doctors/{$dr->id}", $base + ['specialties_present' => 1, 'specialties' => ['gynaecology']])->assertSessionHasErrors('specialties.0');   // not enabled here
        $this->actingAs($this->admin)->put("/doctors/{$dr->id}", $base + ['specialties_present' => 1, 'specialties' => ['nonsense']])->assertSessionHasErrors('specialties.0');
        $this->assertSame(['eye_care'], $dr->fresh()->specialtyKeys());
        $this->actingAs($this->admin)->put("/doctors/{$dr->id}", $base)->assertSessionHasNoErrors();   // no marker: untouched
        $this->assertSame(['eye_care'], $dr->fresh()->specialtyKeys());
    }

    public function test_a_new_doctor_can_be_created_with_specialties_and_nobody_else_can_set_them(): void
    {
        $this->actingAs($this->admin)->post('/doctors', ['name' => 'Dr. New', 'consultation_fee' => 250, 'is_active' => 1, 'specialties' => ['dermatology']])->assertSessionHasNoErrors();
        $this->assertSame(['dermatology'], Doctor::where('name', 'Dr. New')->firstOrFail()->specialtyKeys());
        $this->actingAs($this->rita)->post('/doctors', ['name' => 'Dr. Nope', 'consultation_fee' => 1, 'specialties' => ['eye_care']])->assertForbidden();
        $this->assertSame(0, Doctor::where('name', 'Dr. Nope')->count());
    }

    public function test_deleting_a_link_never_touches_the_doctor_and_another_clinic_cannot_reach_it(): void
    {
        [$user, $dr] = $this->doctor(['eye_care']);
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new \App\Models\Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $this->actingAs($adminB)->put("/doctors/{$dr->id}", ['name' => 'Hacked', 'consultation_fee' => 1, 'specialties_present' => 1, 'specialties' => []])->assertNotFound();
        $this->assertSame(['eye_care'], $dr->fresh()->specialtyKeys());
        $this->assertNotSame('Hacked', $dr->fresh()->name);
    }
}
