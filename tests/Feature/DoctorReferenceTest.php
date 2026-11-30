<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/**
 * A visit or appointment can end up pointing at a doctor this clinic cannot see (a doctor of another clinic, from bad or imported data). The clinic
 * filter correctly hides that doctor, so no page may fail because of it and none may reveal who the doctor is. A doctor who was only soft-deleted
 * is the clinic's own and is still shown by name.
 */
class DoctorReferenceTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private User $admin;

    private Patient $patient;

    private Visit $visit;

    private Appointment $appointment;

    private Doctor $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $ownDoctor = Doctor::factory()->create(['name' => 'Dr. Own Clinic']);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);

        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 1, 'is_active' => true]);
        $this->foreign = (new Doctor(['name' => 'Dr. Secret Elsewhere', 'is_active' => true]))->forceFill(['organization_id' => $b->id]);
        $this->foreign->save();

        $this->visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $ownDoctor->id, 'visit_date' => today(), 'chief_complaint' => 'Cough']);
        $this->actingAs($this->admin)->post('/appointments', [
            'patient_id' => $this->patient->id, 'doctor_id' => $ownDoctor->id, 'appointment_date' => today()->toDateString(), 'appointment_time' => '23:30', 'duration_minutes' => 15, 'reason' => 'Review',
        ])->assertSessionHasNoErrors();
        $this->appointment = Appointment::firstOrFail();

        // the bad references: the rows now point at the other clinic's doctor
        DB::table('visits')->where('id', $this->visit->id)->update(['doctor_id' => $this->foreign->id]);
        DB::table('appointments')->where('id', $this->appointment->id)->update(['doctor_id' => $this->foreign->id, 'status' => 'checked_in', 'visit_id' => $this->visit->id]);
        auth()->logout();
    }

    private function assertSafe($response, string $where): void
    {
        $response->assertOk();
        $this->assertStringNotContainsString('Secret Elsewhere', (string) $response->getContent(), "{$where} revealed the other clinic's doctor");
    }

    public function test_the_patient_timeline_and_record_survive_a_visit_with_an_unavailable_doctor(): void
    {
        $this->actingAs($this->admin);
        $this->assertSafe($this->get(route('patients.show', $this->patient)), 'patient page');
        $page = $this->get(route('records.index', ['patient' => $this->patient, 'tab' => 'timeline']));
        $this->assertSafe($page, 'timeline');
        $page->assertSee('Visit')->assertDontSee('Visit with Doctor not available');   // no invented "with ..." when there is no doctor to name
    }

    public function test_visit_pages_lists_and_the_consultation_survive_it(): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->admin->organization_id)->delete();
        DB::table('organization_specialties')->insert(['organization_id' => $this->admin->organization_id, 'specialty' => 'general_medicine', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organizations')->where('id', $this->admin->organization_id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);

        $this->actingAs($this->admin);
        $this->assertSafe($this->get(route('visits.show', $this->visit)), 'visit page');
        $this->get(route('visits.show', $this->visit))->assertSee('Doctor not available');
        $this->assertSafe($this->get(route('consultations.show', [$this->visit, 'general_medicine'])), 'consultation page');
        $list = $this->dt('/visits', ['visit_date', 'patient', 'doctor', 'chief_complaint', 'actions'], '', [], ['doctor', 'actions']);
        $list->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->assertStringNotContainsString('Secret Elsewhere', (string) $list->getContent());
        $this->assertStringContainsString('Doctor not available', (string) $list->getContent());
        $this->assertSafe($this->get('/dashboard'), 'dashboard');
    }

    public function test_appointment_pages_the_queue_and_the_calendar_survive_it(): void
    {
        $this->actingAs($this->admin);
        $this->assertSafe($this->get(route('appointments.show', $this->appointment)), 'appointment page');
        $this->assertSafe($this->get(route('appointments.slip', $this->appointment)), 'appointment slip');
        $this->assertSafe($this->get(route('appointments.queue')), 'waiting queue');
        $list = $this->dt('/appointments?tab=all', ['when', 'patient', 'doctor', 'reason', 'status', 'actions'], '', ['tab' => 'all'], ['when', 'doctor', 'status', 'actions']);
        $list->assertOk();
        $this->assertStringNotContainsString('Secret Elsewhere', (string) $list->getContent());
        $events = $this->getJson('/appointments/calendar/events?start='.urlencode(today()->subDay()->toIso8601String()).'&end='.urlencode(today()->addDays(2)->toIso8601String()));
        $events->assertOk();
        $this->assertStringNotContainsString('Secret Elsewhere', (string) $events->getContent());
        $this->assertSame(1, count($events->json()));
    }

    public function test_the_other_clinic_still_cannot_see_either_clinics_data(): void
    {
        // tenant isolation is unchanged: the other clinic's own admin sees nothing of this clinic's patient, visit or appointment
        $b = Organization::query()->where('name', 'Beta Clinic')->firstOrFail();
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);

        $this->actingAs($adminB)->get(route('patients.show', $this->patient))->assertNotFound();
        $this->actingAs($adminB)->get(route('visits.show', $this->visit))->assertNotFound();
        $this->actingAs($adminB)->get(route('appointments.show', $this->appointment))->assertNotFound();
    }

    public function test_a_soft_deleted_doctor_of_the_same_clinic_is_still_named(): void
    {
        $retired = Doctor::factory()->create(['name' => 'Dr. Retired Own']);
        DB::table('visits')->where('id', $this->visit->id)->update(['doctor_id' => $retired->id]);
        $retired->delete();

        $this->actingAs($this->admin);
        $this->get(route('records.index', ['patient' => $this->patient, 'tab' => 'timeline']))->assertOk()->assertSee('Visit with Dr. Retired Own');
        $this->get(route('visits.show', $this->visit))->assertOk()->assertSee('Dr. Retired Own')->assertDontSee('Doctor not available');
    }
}
