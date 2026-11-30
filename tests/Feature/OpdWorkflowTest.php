<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ConsultationDiagnosis;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitConsultation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phase A / A2: arrival → waiting queue → consultation → completion, walk-ins, duplicate guards, diagnoses stored as rows. */
class OpdWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $rita;

    private User $drUser;

    private User $otherDrUser;

    private Doctor $dr;

    private Doctor $otherDr;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::query()->firstOrFail();
        DB::table('organization_specialties')->where('organization_id', $this->org->id)->delete();
        DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => 'general_medicine', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organizations')->where('id', $this->org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);

        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->otherDrUser = User::factory()->create()->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        $this->otherDr = Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDrUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210']);
    }

    private function bookToday(?Patient $patient = null, ?Doctor $doctor = null): Appointment
    {
        $this->actingAs($this->rita)->post('/appointments', [
            'patient_id' => ($patient ?? $this->patient)->id, 'doctor_id' => ($doctor ?? $this->dr)->id,
            'appointment_date' => today()->toDateString(), 'appointment_time' => '23:30', 'duration_minutes' => 15, 'reason' => 'Fever',
        ])->assertSessionHasNoErrors();

        return Appointment::latest('id')->firstOrFail();
    }

    private function checkedIn(?Patient $patient = null, ?Doctor $doctor = null): Appointment
    {
        $a = $this->bookToday($patient, $doctor);
        $this->actingAs($this->rita)->post("/appointments/{$a->id}/check-in")->assertRedirect(route('appointments.queue'));

        return $a->fresh();
    }

    private function finalData(array $over = []): array
    {
        return ['action' => 'final', 'data' => $over + ['complaint' => 'Fever for 3 days', 'diagnosis' => 'Viral fever', 'plan' => 'Rest and fluids']];
    }

    // ═══ the whole flow ═══

    public function test_arrival_to_completion_moves_one_appointment_through_every_stage(): void
    {
        $a = $this->checkedIn();
        $this->assertSame(AppointmentStatus::CheckedIn, $a->status);
        $this->assertNotNull($a->checked_in_at);
        $this->assertNotNull($a->visit_id);
        $visitCount = Visit::count();
        $appointmentCount = Appointment::count();

        $this->actingAs($this->rita)->get('/appointments/queue')->assertOk()->assertSee('Asha Verma')->assertSee('Waiting')->assertSee('waiting 0 min');

        // The doctor takes the patient: one specialty enabled, so the consultation opens directly.
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect(route('consultations.show', [$a->visit_id, 'general_medicine']));
        $a->refresh();
        $this->assertSame(AppointmentStatus::InConsultation, $a->status);
        $this->assertNotNull($a->consultation_started_at);

        $this->actingAs($this->drUser)->get('/appointments/queue')->assertOk()->assertSee('With the doctor')->assertSee('Open consultation');

        // The doctor finalizes: the same appointment completes, the visit gets the summary, nothing is duplicated.
        $this->actingAs($this->drUser)->post("/visits/{$a->visit_id}/consultations/general_medicine", $this->finalData())->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::Completed, $a->fresh()->status);
        $visit = Visit::findOrFail($a->visit_id);
        $this->assertSame('Fever for 3 days', $visit->chief_complaint);
        $this->assertSame('Viral fever', $visit->diagnosis);
        $this->assertSame('Rest and fluids', $visit->treatment_given);
        $this->assertSame($visitCount, Visit::count());
        $this->assertSame($appointmentCount, Appointment::count());

        $this->actingAs($this->rita)->get('/appointments/queue')->assertOk()->assertSee('Seen today')->assertSee('Bill');
    }

    public function test_saving_a_draft_moves_a_waiting_patient_to_in_consultation_but_never_completes_it(): void
    {
        $a = $this->checkedIn();
        $this->actingAs($this->drUser)->post("/visits/{$a->visit_id}/consultations/general_medicine", ['action' => 'draft', 'data' => ['complaint' => 'Cough']])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::InConsultation, $a->fresh()->status);
        $this->assertSame('Fever', Visit::find($a->visit_id)->chief_complaint, 'a draft does not rewrite the visit');

        // A failed finalize (diagnosis missing) leaves everything as it was.
        $this->actingAs($this->drUser)->post("/visits/{$a->visit_id}/consultations/general_medicine", ['action' => 'final', 'data' => ['complaint' => 'Cough']])->assertSessionHasErrors('data.diagnosis');
        $this->assertSame(AppointmentStatus::InConsultation, $a->fresh()->status);
        $this->assertTrue(VisitConsultation::firstOrFail()->status->value === 'draft');
    }

    public function test_starting_twice_is_harmless_and_the_wrong_people_cannot_start(): void
    {
        $a = $this->checkedIn();

        $this->actingAs($this->otherDrUser)->post("/appointments/{$a->id}/start-consultation")->assertForbidden();   // another doctor's patient
        $this->actingAs($this->rita)->post("/appointments/{$a->id}/start-consultation")->assertForbidden();           // the front desk does not write consultations
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);

        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect();
        $started = $a->fresh()->consultation_started_at;
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect();
        $this->assertEquals($started, $a->fresh()->consultation_started_at);
        $this->assertSame(AppointmentStatus::InConsultation, $a->fresh()->status);
    }

    public function test_a_patient_who_has_not_arrived_cannot_be_started(): void
    {
        $a = $this->bookToday();
        $this->actingAs($this->admin)->post("/appointments/{$a->id}/start-consultation")->assertForbidden();
        $this->assertSame(AppointmentStatus::Scheduled, $a->fresh()->status);
    }

    public function test_only_finalizing_completes_a_patient_who_is_with_the_doctor_the_front_desk_cannot(): void
    {
        $a = $this->checkedIn();
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation");

        $this->actingAs($this->rita)->post("/appointments/{$a->id}/complete", ['reason' => 'Looks finished to me'])->assertForbidden();
        $this->assertSame(AppointmentStatus::InConsultation, $a->fresh()->status);
        $button = 'data-url="'.url("/appointments/{$a->id}/complete").'"';
        $this->actingAs($this->rita)->get('/appointments/queue')->assertDontSee($button, false);   // no button for the front desk
        $this->actingAs($this->drUser)->get('/appointments/queue')->assertSee($button, false);      // the doctor it is with has the exception
        $this->actingAs($this->otherDrUser)->get('/appointments/queue')->assertDontSee($button, false);
    }

    public function test_finalizing_a_visit_with_no_appointment_still_works(): void
    {
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $this->actingAs($this->drUser)->post("/visits/{$visit->id}/consultations/general_medicine", $this->finalData())->assertSessionHasNoErrors();
        $this->assertSame('Viral fever', $visit->fresh()->diagnosis);
    }

    // ═══ walk-ins ═══

    public function test_a_walk_in_joins_the_queue_as_one_record_with_its_visit(): void
    {
        $this->actingAs($this->rita)->post('/appointments/walk-in', ['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'reason' => 'Headache'])
            ->assertSessionHasNoErrors()->assertRedirect(route('appointments.queue'));

        $a = Appointment::firstOrFail();
        $this->assertSame('walk_in', $a->source);
        $this->assertSame(AppointmentStatus::CheckedIn, $a->status);
        $this->assertNotNull($a->visit_id);
        $this->assertSame(1, Visit::count());
        $this->assertSame('Headache', Visit::first()->chief_complaint);

        $this->actingAs($this->rita)->get('/appointments/queue')->assertSee('Asha Verma')->assertSee('Walk-in');
        $this->actingAs($this->drUser)->post("/appointments/{$a->id}/start-consultation")->assertRedirect();
    }

    public function test_a_walk_in_can_register_a_new_patient_in_the_same_step(): void
    {
        $this->actingAs($this->rita)->post('/appointments/walk-in', [
            'new_patient' => ['name' => 'Ravi Kumar', 'gender' => 'male', 'phone' => '9123456780'], 'doctor_id' => $this->dr->id,
        ])->assertSessionHasNoErrors();

        $p = Patient::where('name', 'Ravi Kumar')->firstOrFail();
        $this->assertSame($p->id, Appointment::firstOrFail()->patient_id);
        $this->assertSame(1, Visit::where('patient_id', $p->id)->count());
    }

    public function test_walk_in_validation_failures_create_nothing(): void
    {
        $this->actingAs($this->rita);
        $this->post('/appointments/walk-in', ['doctor_id' => $this->dr->id])->assertSessionHasErrors('patient_id');
        $this->post('/appointments/walk-in', ['patient_id' => $this->patient->id])->assertSessionHasErrors('doctor_id');
        $this->post('/appointments/walk-in', ['new_patient' => ['name' => 'Asha Verma', 'gender' => 'female', 'phone' => '9876543210'], 'doctor_id' => $this->dr->id])->assertSessionHasErrors('new_patient.phone');
        $this->post('/appointments/walk-in', ['new_patient' => ['name' => 'X', 'gender' => 'female', 'phone' => '123'], 'doctor_id' => $this->dr->id])->assertSessionHasErrors('new_patient.phone');
        $this->assertSame(0, Appointment::count());
        $this->assertSame(0, Visit::count());
    }

    public function test_a_doctor_cannot_register_walk_ins(): void
    {
        $this->actingAs($this->drUser)->post('/appointments/walk-in', ['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id])->assertForbidden();
        $this->assertSame(0, Appointment::count());
    }

    // ═══ queue visibility and isolation ═══

    public function test_a_doctor_sees_only_their_own_patients_in_the_queue(): void
    {
        $other = Patient::factory()->create(['name' => 'Zed Other']);
        $this->checkedIn();
        $this->checkedIn($other, $this->otherDr);
        $this->flushSession();   // the check-in toast of the previous request must not count as page content

        $this->actingAs($this->drUser)->get('/appointments/queue')->assertSee('Asha Verma')->assertDontSee('Zed Other');
        $this->actingAs($this->otherDrUser)->get('/appointments/queue')->assertSee('Zed Other')->assertDontSee('Asha Verma');
        $this->actingAs($this->rita)->get('/appointments/queue')->assertSee('Asha Verma')->assertSee('Zed Other');
    }

    public function test_another_clinic_never_sees_this_clinics_queue(): void
    {
        $this->checkedIn();

        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $this->flushSession();

        $this->actingAs($adminB)->get('/appointments/queue')->assertOk()->assertDontSee('Asha Verma');
        $a = Appointment::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($adminB)->post("/appointments/{$a->id}/start-consultation")->assertNotFound();
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);
    }

    public function test_the_queue_needs_the_appointments_permission(): void
    {
        $this->get('/appointments/queue')->assertRedirect();
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->get('/appointments/queue')->assertForbidden();
    }

    // ═══ duplicate guards ═══

    public function test_a_second_visit_for_the_same_patient_doctor_and_day_needs_confirmation(): void
    {
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'visit_date' => today()]);
        $payload = ['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'visit_date' => today()->toDateString(), 'chief_complaint' => 'Again'];

        $this->actingAs($this->admin)->post('/visits', $payload)->assertSessionHasErrors('confirm_duplicate');
        $this->assertSame(1, Visit::count());

        $this->actingAs($this->admin)->post('/visits', $payload + ['confirm_duplicate' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, Visit::count());

        // another doctor the same day is a different visit, no confirmation needed
        $this->actingAs($this->admin)->post('/visits', ['doctor_id' => $this->otherDr->id] + $payload)->assertSessionHasNoErrors();
    }

    public function test_the_same_name_and_birth_date_under_another_number_needs_confirmation(): void
    {
        Patient::factory()->create(['name' => 'Meena Iyer', 'phone' => '9000000001', 'date_of_birth' => '1990-05-05']);
        $payload = ['name' => 'meena iyer ', 'gender' => 'female', 'phone' => '9000000002', 'date_of_birth' => '1990-05-05'];

        $this->actingAs($this->rita)->post('/patients', $payload)->assertSessionHasErrors('confirm_duplicate');
        $this->assertSame(0, Patient::where('phone', '9000000002')->count());

        $this->actingAs($this->rita)->post('/patients', $payload + ['confirm_duplicate' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, Patient::where('phone', '9000000002')->count());
    }

    // ═══ diagnoses as rows ═══

    public function test_diagnoses_are_stored_as_rows_with_codes_and_notes(): void
    {
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $this->actingAs($this->drUser)->post("/visits/{$visit->id}/consultations/general_medicine", $this->finalData() + [
            'primary_diagnosis_code' => 'B34.9', 'primary_diagnosis_notes' => 'Likely viral',
            'diagnoses' => [['diagnosis' => 'Dehydration', 'code' => 'E86', 'notes' => 'Mild'], ['diagnosis' => 'Anaemia'], ['diagnosis' => '', 'code' => '', 'notes' => '']],
        ])->assertSessionHasNoErrors();

        $rows = ConsultationDiagnosis::orderBy('position')->get();
        $this->assertCount(3, $rows);   // primary + 2 additional; the blank row was dropped
        $this->assertTrue($rows[0]->is_primary);
        $this->assertSame(['Viral fever', 'B34.9', 'Likely viral'], [$rows[0]->diagnosis, $rows[0]->code, $rows[0]->notes]);
        $this->assertSame(['Dehydration', 'E86', 'Mild'], [$rows[1]->diagnosis, $rows[1]->code, $rows[1]->notes]);
        $this->assertSame('Anaemia', $rows[2]->diagnosis);
        $consultation = VisitConsultation::firstOrFail();
        $this->assertSame($visit->organization_id, $rows[0]->organization_id);
        $this->assertSame($visit->branch_id, $rows[0]->branch_id);
        $this->assertSame($this->patient->id, $rows[0]->patient_id);
        $this->assertSame(3, $consultation->diagnoses()->count());

        $this->actingAs($this->drUser)->get("/visits/{$visit->id}/consultations/general_medicine")->assertSee('Dehydration')->assertSee('E86')->assertSee('Anaemia');
        $this->actingAs($this->drUser)->get("/visits/{$visit->id}/consultations/general_medicine/print")->assertSee('Dehydration')->assertSee('B34.9');
    }

    public function test_saving_again_replaces_the_set_and_a_final_consultation_keeps_its_rows(): void
    {
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $url = "/visits/{$visit->id}/consultations/general_medicine";
        $this->actingAs($this->drUser)->post($url, ['action' => 'draft', 'data' => ['diagnosis' => 'First'], 'diagnoses' => [['diagnosis' => 'A'], ['diagnosis' => 'B']]]);
        $this->assertSame(['First', 'A', 'B'], ConsultationDiagnosis::orderBy('position')->pluck('diagnosis')->all());

        $this->actingAs($this->drUser)->post($url, ['action' => 'draft', 'data' => ['diagnosis' => 'Second'], 'diagnoses' => [['diagnosis' => 'C']]]);
        $this->assertSame(['Second', 'C'], ConsultationDiagnosis::orderBy('position')->pluck('diagnosis')->all());

        $this->actingAs($this->drUser)->post($url, $this->finalData(['diagnosis' => 'Final dx']) + ['diagnoses' => [['diagnosis' => 'D']]]);
        $this->actingAs($this->drUser)->post($url, ['action' => 'draft', 'data' => ['diagnosis' => 'Sneaky'], 'diagnoses' => [['diagnosis' => 'E']]])->assertSessionHasErrors('consultation');
        $this->assertSame(['Final dx', 'D'], ConsultationDiagnosis::orderBy('position')->pluck('diagnosis')->all());
    }

    public function test_diagnosis_input_is_validated(): void
    {
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $url = "/visits/{$visit->id}/consultations/general_medicine";
        $this->actingAs($this->drUser);
        $this->post($url, $this->finalData() + ['diagnoses' => [['diagnosis' => 'X', 'code' => '<script>']]])->assertSessionHasErrors('diagnoses.0.code');
        $this->post($url, $this->finalData() + ['diagnoses' => [['diagnosis' => str_repeat('x', 300)]]])->assertSessionHasErrors('diagnoses.0.diagnosis');
        $this->post($url, $this->finalData() + ['diagnoses' => [['code' => 'E11']]])->assertSessionHasErrors('diagnoses.0.diagnosis');
        $this->post($url, $this->finalData() + ['diagnoses' => array_fill(0, 11, ['diagnosis' => 'Too many'])])->assertSessionHasErrors('diagnoses');
        $this->post($url, $this->finalData() + ['primary_diagnosis_code' => 'bad;code'])->assertSessionHasErrors('primary_diagnosis_code');
        $this->assertSame(0, ConsultationDiagnosis::count());
    }

    public function test_diagnosis_suggestions_come_from_this_clinics_own_history_only(): void
    {
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $this->actingAs($this->drUser)->post("/visits/{$visit->id}/consultations/general_medicine", $this->finalData(['diagnosis' => 'Viral fever']) + ['diagnoses' => [['diagnosis' => 'Viral pharyngitis']]]);

        $this->actingAs($this->drUser)->getJson('/consultations/diagnosis-suggestions?q=viral')->assertOk()->assertJson(['Viral fever', 'Viral pharyngitis']);
        $this->actingAs($this->drUser)->getJson('/consultations/diagnosis-suggestions?q=v')->assertOk()->assertExactJson([]);   // too short
        $this->actingAs($this->drUser)->getJson('/consultations/diagnosis-suggestions?q=%25')->assertOk()->assertExactJson([]);   // a wildcard is searched literally
        $this->actingAs($this->rita)->getJson('/consultations/diagnosis-suggestions?q=viral')->assertForbidden();

        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $drB = User::factory()->create(['organization_id' => $b->id])->assignRole('doctor');
        $drB->branches()->attach($branchB->id);
        $this->actingAs($drB)->getJson('/consultations/diagnosis-suggestions?q=viral')->assertOk()->assertExactJson([]);
    }

    public function test_the_consultation_page_shows_background_previous_visit_and_the_diagnoses_card(): void
    {
        $this->patient->forceFill(['allergies' => 'Penicillin'])->save();
        $old = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'visit_date' => today()->subDays(10)]);
        $this->actingAs($this->drUser)->post("/visits/{$old->id}/consultations/general_medicine", $this->finalData(['diagnosis' => 'Old gastritis', 'pulse' => 88]));

        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $this->actingAs($this->drUser)->get("/visits/{$visit->id}/consultations/general_medicine")->assertOk()
            ->assertSee('Medical background')->assertSee('Previous consultation')->assertSee('Old gastritis')->assertSee('Pulse 88', false)
            ->assertSee('Penicillin')->assertSee('Additional diagnoses')->assertSee('Chief complaint')->assertSee('Severity')->assertSee('Precautions');
    }

    public function test_basic_templates_now_record_vitals_too(): void
    {
        DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => 'ent', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        $this->actingAs($this->drUser)->post("/visits/{$visit->id}/consultations/ent", ['action' => 'draft', 'data' => ['complaint' => 'Ear pain', 'bp_sys' => 120, 'bp_dia' => 80, 'pulse' => 70, 'complaint_duration' => '2 days', 'complaint_severity' => 'mild']])->assertSessionHasNoErrors();
        $data = VisitConsultation::where('specialty', 'ent')->firstOrFail()->data;
        $this->assertSame(70, $data['pulse']);
        $this->assertSame('mild', $data['complaint_severity']);
        $this->assertArrayNotHasKey('weight_kg', $data, 'a blank vital is absent, never zero');
        $this->actingAs($this->drUser)->post("/visits/{$visit->id}/consultations/ent", ['action' => 'draft', 'data' => ['bp_sys' => 120]])->assertSessionHasErrors('data.bp_dia');
    }

    public function test_the_migration_copied_existing_primary_diagnoses_once(): void
    {
        $visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        // A consultation written before the diagnoses table existed: JSON only, no row.
        $c = (new VisitConsultation)->belongToVisit($visit);
        $c->forceFill(['specialty' => 'general_medicine', 'template_key' => 'general_medicine', 'template_version' => 1, 'data' => ['diagnosis' => 'Legacy   diagnosis', 'complaint' => 'x'], 'status' => 'final'])->saveQuietly();
        $this->assertSame(0, ConsultationDiagnosis::count());

        $migration = require database_path('migrations/2027_03_21_100000_opd_workflow_and_consultation_diagnoses.php');
        $migration->up();
        $migration->up();   // idempotent

        $rows = ConsultationDiagnosis::where('visit_consultation_id', $c->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Legacy diagnosis', $rows[0]->diagnosis);
        $this->assertTrue($rows[0]->is_primary);
        $this->assertEqualsCanonicalizing(['diagnosis' => 'Legacy   diagnosis', 'complaint' => 'x'], $c->fresh()->data, 'the JSON record is untouched');   // MySQL may reorder JSON keys
    }
}
