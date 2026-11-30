<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitConsultation;
use App\Services\Consultation\ConsultationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The usability and workflow correction pass: no-specialty fallback, specialty choice, allergy states, completion rule, layout and cosmetics. */
class OpdCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $rita;

    private User $drUser;

    private Doctor $dr;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::query()->firstOrFail();
        $this->specialties([], null, 'unconfigured');   // the test clinic starts with nothing enabled

        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210', 'allergies' => null]);
    }

    /** @param list<string> $enabled */
    private function specialties(array $enabled, ?string $primary, string $state = 'confirmed'): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->org->id)->delete();
        foreach ($enabled as $k) {
            DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => $k, 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('organizations')->where('id', $this->org->id)->update(['specialty_state' => $state, 'primary_specialty' => $primary]);
    }

    private function arrived(?Patient $patient = null): Appointment
    {
        $this->actingAs($this->rita)->post('/appointments', [
            'patient_id' => ($patient ?? $this->patient)->id, 'doctor_id' => $this->dr->id,
            'appointment_date' => today()->toDateString(), 'appointment_time' => '23:30', 'duration_minutes' => 15, 'reason' => 'Fever',
        ])->assertSessionHasNoErrors();
        $a = Appointment::latest('id')->firstOrFail();
        $this->actingAs($this->rita)->post("/appointments/{$a->id}/check-in");

        return $a->fresh();
    }

    private function final(array $over = []): array
    {
        return ['action' => 'final', 'data' => $over + ['complaint' => 'Fever', 'diagnosis' => 'Viral fever']];
    }

    // ═══ Priority 1: no specialty is never a dead end ═══

    public function test_a_clinic_with_no_specialty_gets_the_general_consultation_and_nothing_is_changed(): void
    {
        $a = $this->arrived();

        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect(route('consultations.show', [$a->visit_id, 'custom']));
        $this->assertSame(AppointmentStatus::InConsultation, $a->fresh()->status);

        $page = $this->actingAs($this->drUser)->get(route('consultations.show', [$a->visit_id, 'custom']))->assertOk();
        $page->assertSee('data-cons-form', false)->assertSee('Chief complaint')->assertSee('Vitals')->assertSee('Additional diagnoses')->assertDontSee('Custom consultation');

        // The doctor can write, finalize and complete the appointment with it.
        $this->actingAs($this->drUser)->post(route('consultations.save', [$a->visit_id, 'custom']), $this->final())->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::Completed, $a->fresh()->status);
        $this->assertSame('basic', VisitConsultation::firstOrFail()->template_key);

        // No specialty was enabled, no state changed, nothing invented.
        $this->assertSame(0, DB::table('organization_specialties')->where('organization_id', $this->org->id)->count());
        $this->assertSame('unconfigured', DB::table('organizations')->where('id', $this->org->id)->value('specialty_state'));
        $this->assertNull(DB::table('organizations')->where('id', $this->org->id)->value('primary_specialty'));
    }

    public function test_a_clinic_with_only_dental_enabled_also_gets_the_general_consultation(): void
    {
        $this->specialties(['dental'], 'dental');   // dental has its own module and no consultation template
        $a = $this->arrived();
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect(route('consultations.show', [$a->visit_id, 'custom']));
    }

    public function test_the_visit_page_offers_the_general_consultation_instead_of_a_dead_end(): void
    {
        $a = $this->arrived();
        $this->actingAs($this->drUser)->get(route('visits.show', $a->visit_id))->assertOk()->assertDontSee('No consultation template is available')->assertSee(route('consultations.show', [$a->visit_id, 'custom']), false);
    }

    public function test_the_general_consultation_is_closed_once_the_clinic_has_a_real_specialty(): void
    {
        $this->specialties(['general_medicine'], 'general_medicine');
        $a = $this->arrived();
        $this->actingAs($this->drUser)->get(route('consultations.show', [$a->visit_id, 'custom']))->assertNotFound();
        $this->actingAs($this->drUser)->post(route('consultations.save', [$a->visit_id, 'custom']), $this->final())->assertNotFound();
        $this->assertSame(0, VisitConsultation::count());
    }

    public function test_a_general_consultation_already_written_stays_readable_after_a_specialty_is_enabled_later(): void
    {
        $a = $this->arrived();
        $this->actingAs($this->drUser)->post(route('consultations.save', [$a->visit_id, 'custom']), $this->final(['complaint' => 'Written before specialties']))->assertSessionHasNoErrors();

        $this->specialties(['general_medicine'], 'general_medicine');
        $this->actingAs($this->drUser)->get(route('consultations.show', [$a->visit_id, 'custom']))->assertOk()->assertSee('Written before specialties');
        $this->actingAs($this->drUser)->get(route('visits.show', $a->visit_id))->assertSee(route('consultations.show', [$a->visit_id, 'custom']), false);
    }

    public function test_an_appointment_is_not_started_when_no_usable_consultation_exists(): void
    {
        $a = $this->arrived();
        $this->mock(ConsultationService::class, fn ($m) => $m->shouldReceive('target')->once()->andReturn(['usable' => false, 'specialty' => null, 'needs_choice' => false]));

        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect(route('appointments.queue'))->assertSessionHas('error');
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status, 'never stuck in consultation without a form');
        $this->assertNull($a->fresh()->consultation_started_at);
    }

    public function test_a_user_who_cannot_write_consultations_has_no_usable_target(): void
    {
        $a = $this->arrived();
        $visit = Visit::findOrFail($a->visit_id);
        $svc = app(ConsultationService::class);
        $this->assertFalse($svc->target($visit, $this->rita)['usable']);
        $this->assertTrue($svc->target($visit, $this->drUser)['usable']);
    }

    // ═══ Priority 5: the specialty is chosen automatically when a safe default exists ═══

    public function test_several_specialties_use_the_primary_one_without_an_extra_page(): void
    {
        $this->specialties(['dermatology', 'general_medicine', 'ent'], 'general_medicine');
        $a = $this->arrived();
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect(route('consultations.show', [$a->visit_id, 'general_medicine']));
    }

    public function test_several_specialties_with_no_usable_primary_ask_the_doctor_to_choose(): void
    {
        $this->specialties(['dermatology', 'general_medicine'], 'dental');   // the primary has no consultation template
        $a = $this->arrived();
        $res = $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation");
        $res->assertRedirect(route('visits.show', $a->visit_id).'#consultation-panel')->assertSessionHas('info');
        $this->assertSame(AppointmentStatus::InConsultation, $a->fresh()->status);

        $this->actingAs($this->drUser)->get(route('visits.show', $a->visit_id))->assertSee('id="consultation-panel"', false)
            ->assertSee(route('consultations.show', [$a->visit_id, 'dermatology']), false)->assertSee(route('consultations.show', [$a->visit_id, 'general_medicine']), false);
    }

    public function test_a_consultation_already_started_is_the_one_that_opens_again(): void
    {
        $this->specialties(['dermatology', 'general_medicine'], 'dental');
        $a = $this->arrived();
        $this->actingAs($this->drUser)->post(route('consultations.save', [$a->visit_id, 'dermatology']), ['action' => 'draft', 'data' => ['complaint' => 'Rash']])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect(route('consultations.show', [$a->visit_id, 'dermatology']));
    }

    // ═══ Priority 2: allergy information is stated, never assumed ═══

    private function consultationPage(Appointment $a)
    {
        $this->specialties(['general_medicine'], 'general_medicine');

        return $this->actingAs($this->drUser)->get(route('consultations.show', [$a->visit_id, 'general_medicine']));
    }

    public function test_unknown_allergy_status_is_shown_as_unknown_never_as_none(): void
    {
        $a = $this->arrived();
        $this->assertSame('unknown', $this->patient->fresh()->allergyState());
        $this->consultationPage($a)->assertOk()->assertSee('data-allergy-state="unknown"', false)->assertSee('Allergy status not recorded')->assertDontSee('No known allergies');
    }

    public function test_recorded_allergies_are_a_red_warning_with_their_review_state(): void
    {
        $this->patient->forceFill(['allergies' => 'Penicillin (rash)'])->save();
        $a = $this->arrived();
        $page = $this->consultationPage($a)->assertOk();
        $page->assertSee('data-allergy-state="recorded"', false)->assertSee('Penicillin (rash)')->assertSee('Not yet reviewed with the patient');

        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => 'Penicillin (rash)', 'allergies_reviewed' => '1'])->assertSessionHasNoErrors();
        $this->consultationPage($a)->assertSee('Reviewed with the patient on')->assertDontSee('Not yet reviewed with the patient');
    }

    public function test_none_known_is_only_ever_set_by_an_explicit_confirmation(): void
    {
        $a = $this->arrived();
        // Saving the profile form with an empty allergy box leaves the state unknown.
        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => '', 'medical_history' => 'None'])->assertSessionHasNoErrors();
        $this->assertSame('unknown', $this->patient->fresh()->allergyState());

        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => '', 'allergy_none_known' => '1'])->assertSessionHasNoErrors();
        $p = $this->patient->fresh();
        $this->assertSame('none_known', $p->allergyState());
        $this->assertNotNull($p->allergies_verified_at);
        $this->consultationPage($a)->assertSee('data-allergy-state="none_known"', false)->assertSee('No known allergies')->assertDontSee('Allergy status not recorded');

        // the confirmation can be taken back: it returns to unknown, not to "none"
        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => ''])->assertSessionHasNoErrors();
        $this->assertSame('unknown', $this->patient->fresh()->allergyState());
    }

    public function test_listing_allergies_and_confirming_none_together_is_refused(): void
    {
        $this->arrived();   // the doctor now has a visit with this patient
        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => 'Latex', 'allergy_none_known' => '1'])->assertSessionHasErrors('allergy_none_known');
        $this->assertNull($this->patient->fresh()->allergies);
    }

    public function test_adding_allergies_clears_none_known_and_an_edit_elsewhere_resets_the_review(): void
    {
        $this->arrived();
        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => '', 'allergy_none_known' => '1']);
        $this->actingAs($this->drUser)->put(route('records.profile.update', $this->patient), ['allergies' => 'Sulfa drugs', 'allergies_reviewed' => '1']);
        $p = $this->patient->fresh();
        $this->assertSame('recorded', $p->allergyState());
        $this->assertNull($p->allergy_status);
        $this->assertNotNull($p->allergies_verified_at);

        // the registration form changes the text: nobody has confirmed the new text with the patient
        $p->allergies = 'Sulfa drugs, aspirin';
        $p->save();
        $this->assertNull($p->fresh()->allergies_verified_at);
    }

    public function test_the_allergy_banner_comes_before_the_form_and_is_on_the_prescription_entry(): void
    {
        $this->patient->forceFill(['allergies' => 'Latex'])->save();
        $a = $this->arrived();
        $html = (string) $this->consultationPage($a)->getContent();
        $this->assertLessThan(strpos($html, 'data-cons-form'), strpos($html, 'data-allergy-state='), 'the warning is above the form, on every screen width');

        $rx = (string) $this->actingAs($this->drUser)->get(route('records.index', ['patient' => $this->patient, 'tab' => 'prescriptions']))->assertOk()->getContent();
        $modal = substr($rx, strpos($rx, 'id="rxModal"'));
        $this->assertStringContainsString('data-allergy-state="recorded"', $modal);
        $this->assertStringContainsString('Latex', $modal);
    }

    public function test_the_patient_card_wording_matches_the_three_states(): void
    {
        $this->actingAs($this->admin)->get(route('patients.show', $this->patient))->assertOk()->assertSee('Not recorded');
        $this->patient->forceFill(['allergies' => 'Latex'])->save();
        $this->actingAs($this->admin)->get(route('patients.show', $this->patient))->assertSee('Latex');
        $this->patient->forceFill(['allergies' => null, 'allergy_status' => 'none_known'])->save();
        $this->actingAs($this->admin)->get(route('patients.show', $this->patient))->assertSee('No known allergies');
    }

    // ═══ Priority 3: completion is the doctor's finalization ═══

    public function test_the_waiting_queue_shows_the_front_desk_no_way_to_close_a_visit(): void
    {
        $a = $this->arrived();
        $button = 'data-url="'.url("/appointments/{$a->id}/complete").'"';
        $this->actingAs($this->rita)->get('/appointments/queue')->assertOk()->assertDontSee($button, false)->assertDontSee('Completed</button>', false);
        $this->actingAs($this->rita)->get(route('appointments.show', $a))->assertDontSee($button, false);
        $this->actingAs($this->rita)->post("/appointments/{$a->id}/complete", ['reason' => 'Patient has gone home'])->assertForbidden();
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);
    }

    // ═══ Priority 4: the diagnoses card follows the Diagnosis field ═══

    public function test_the_diagnoses_card_sits_directly_after_the_diagnosis_field(): void
    {
        $a = $this->arrived();
        $html = (string) $this->consultationPage($a)->getContent();
        $diagnosis = strpos($html, 'id="f-diagnosis"');
        $extra = strpos($html, 'Additional diagnoses');
        $advice = strpos($html, 'id="f-advice"');
        $follow = strpos($html, 'id="f-follow_up_date"');
        $this->assertNotFalse($diagnosis);
        $this->assertTrue($diagnosis < $extra && $extra < $advice && $advice < $follow, 'order: Diagnosis, Additional diagnoses, Advice, Follow-up');
        $this->assertSame(1, substr_count($html, '<div data-dx-list'));
    }

    // ═══ Priority 6: cosmetics ═══

    public function test_a_patient_without_a_date_of_birth_has_no_dash_next_to_the_name(): void
    {
        $this->patient->forceFill(['date_of_birth' => null])->save();
        $a = $this->arrived();
        $queue = (string) $this->actingAs($this->rita)->get('/appointments/queue')->getContent();
        $this->assertStringNotContainsString($this->patient->uhid.' · —', preg_replace('/\s+/', ' ', strip_tags($queue)));
        $page = preg_replace('/\s+/', ' ', strip_tags((string) $this->consultationPage($a)->getContent()));
        $this->assertStringNotContainsString($this->patient->uhid.' · —', $page);
        $this->assertNull($this->patient->fresh()->ageText());
    }

    public function test_the_toast_no_longer_covers_the_page_title(): void
    {
        $js = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString("positionClass: 'toast-bottom-right'", $js);
        $this->assertStringNotContainsString("positionClass: 'toast-top-center'", $js);
    }

    public function test_the_finalized_diagnoses_card_has_padded_rows_and_no_clipped_edge(): void
    {
        $a = $this->arrived();
        $this->specialties(['general_medicine'], 'general_medicine');
        $this->actingAs($this->drUser)->post(route('consultations.save', [$a->visit_id, 'general_medicine']), $this->final() + ['diagnoses' => [['diagnosis' => 'Dehydration']]])->assertSessionHasNoErrors();
        $html = (string) $this->actingAs($this->drUser)->get(route('consultations.show', [$a->visit_id, 'general_medicine']))->getContent();
        $this->assertStringContainsString('Dehydration', $html);
        $this->assertStringNotContainsString('list-group-flush', substr($html, strpos($html, 'Diagnoses') ?: 0, 1500), 'the card body now wraps the rows with normal padding');
    }
}
