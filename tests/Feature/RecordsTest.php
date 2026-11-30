<?php

namespace Tests\Feature;

use App\Enums\ClinicalNoteType;
use App\Enums\ConditionStatus;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientClinicalNote;
use App\Models\PatientCondition;
use App\Models\PatientDocument;
use App\Models\PatientMedicalProfile;
use App\Models\PatientMedication;
use App\Models\PatientPrescription;
use App\Models\User;
use App\Models\Visit;
use App\Services\AppointmentService;
use App\Services\PatientRecordService;
use App\Services\PatientTimeline;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase 4: medical history, conditions, medications, notes, prescriptions, private documents, timeline, and who may do what. */
class RecordsTest extends TestCase
{
    use RefreshDatabase;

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
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create(['name' => 'Dr User'])->assignRole('doctor');
        $this->otherDrUser = User::factory()->create(['name' => 'Other Dr User'])->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        $this->otherDr = Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDrUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'allergies' => 'Penicillin']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'diagnosis' => 'Gingivitis']);   // Dr. Rao treats her
    }

    private function url(string $path = '', ?Patient $patient = null): string
    {
        return '/patients/'.($patient ?? $this->patient)->id.'/records'.$path;
    }

    private function pdf(string $name = 'report.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    private function upload(User $user, ?Patient $patient = null, array $over = [])
    {
        return $this->actingAs($user)->post($this->url('/documents', $patient), array_merge(['file' => $this->pdf(), 'category' => 'lab_report', 'title' => 'Blood report'], $over));
    }

    private function in(Branch $branch, callable $do): mixed
    {
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    // ═══ permissions per role ═══

    public function test_permissions_per_role(): void
    {
        foreach (['records.view', 'records.manage', 'prescriptions.manage', 'records.documents'] as $p) {
            $this->assertTrue($this->admin->can($p));
            $this->assertTrue($this->drUser->can($p));
            $this->assertFalse($this->rita->can($p));
        }
    }

    // ═══ history and allergies ═══

    public function test_doctor_saves_history_and_allergies_with_an_audit_trail(): void
    {
        $this->actingAs($this->drUser)->put($this->url('/profile'), [
            'allergies' => 'Penicillin, latex', 'medical_history' => 'Asthma since childhood', 'surgical_history' => 'Appendectomy 2015', 'family_history' => 'Father: diabetes',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $profile = PatientMedicalProfile::where('patient_id', $this->patient->id)->firstOrFail();
        $this->assertSame('Asthma since childhood', $profile->medical_history);
        $this->assertSame('Appendectomy 2015', $profile->surgical_history);
        $this->assertSame('Father: diabetes', $profile->family_history);
        $this->assertSame('Penicillin, latex', $this->patient->fresh()->allergies);   // reused from the patient, not duplicated
        $this->assertSame($this->patient->branch_id, $profile->branch_id);

        $log = ActivityLog::where('subject_type', 'records_profile')->where('event', 'allergies updated')->firstOrFail();
        $sorted = function (array $values): array {   // MySQL may reorder the keys of a JSON column
            ksort($values);

            return $values;
        };
        $this->assertSame(['allergies' => 'Penicillin', 'state' => 'recorded'], $sorted($log->old_values));
        $this->assertSame(['allergies' => 'Penicillin, latex', 'reviewed' => true, 'state' => 'recorded'], $sorted($log->new_values));
        $this->assertSame($this->drUser->id, $log->user_id);
        $this->assertTrue(ActivityLog::where('subject_type', 'records_profile')->where('event', 'created')->exists());

        // a later change is logged with old and new values
        $this->actingAs($this->drUser)->put($this->url('/profile'), ['allergies' => 'Penicillin, latex', 'medical_history' => 'Asthma, controlled'])->assertSessionHasNoErrors();
        $update = ActivityLog::where('subject_type', 'records_profile')->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame('Asthma since childhood', $update->old_values['medical_history']);
        $this->assertSame('Asthma, controlled', $update->new_values['medical_history']);
    }

    public function test_history_validation(): void
    {
        $this->actingAs($this->drUser)->put($this->url('/profile'), ['allergies' => str_repeat('x', 1001)])->assertSessionHasErrors('allergies');
        $this->assertNull(PatientMedicalProfile::first());
    }

    // ═══ conditions ═══

    public function test_condition_crud_validation_and_audit(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => '', 'status' => 'active'])->assertSessionHasErrors('name');
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Diabetes', 'status' => 'nonsense'])->assertSessionHasErrors('status');
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Diabetes', 'status' => 'active', 'diagnosed_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('diagnosed_on');

        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Type 2 diabetes', 'status' => 'chronic', 'diagnosed_on' => '2020-01-15'])->assertRedirect(route('records.index', ['patient' => $this->patient, 'tab' => 'conditions']));
        $condition = PatientCondition::firstOrFail();
        $this->assertSame(ConditionStatus::Chronic, $condition->status);
        $this->assertSame($this->patient->id, $condition->patient_id);
        $this->assertSame($this->drUser->id, $condition->created_by);

        $this->actingAs($this->drUser)->put($this->url("/conditions/{$condition->id}"), ['name' => 'Type 2 diabetes', 'status' => 'resolved'])->assertSessionHasNoErrors();
        $log = ActivityLog::where('subject_type', 'records_condition')->where('event', 'updated')->firstOrFail();
        $this->assertSame('chronic', $log->old_values['status']);
        $this->assertSame('resolved', $log->new_values['status']);

        $this->actingAs($this->drUser)->delete($this->url("/conditions/{$condition->id}"))->assertRedirect();
        $this->assertNull(PatientCondition::find($condition->id));
        $this->assertNotNull(PatientCondition::withTrashed()->find($condition->id));   // never hard-deleted
        $this->assertTrue(ActivityLog::where('subject_type', 'records_condition')->where('event', 'deleted')->exists());
    }

    // ═══ medications ═══

    public function test_medication_crud_and_stopped_means_not_current(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/medications'), ['name' => 'Metformin', 'dosage' => '500 mg', 'frequency' => 'twice a day', 'is_current' => '1'])->assertSessionHasNoErrors();
        $m = PatientMedication::firstOrFail();
        $this->assertTrue($m->is_current);

        $this->actingAs($this->drUser)->post($this->url('/medications'), ['name' => 'Old', 'started_on' => '2024-05-01', 'stopped_on' => '2024-04-01'])->assertSessionHasErrors('stopped_on');

        $this->actingAs($this->drUser)->put($this->url("/medications/{$m->id}"), ['name' => 'Metformin', 'is_current' => '1', 'stopped_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->assertFalse($m->fresh()->is_current);
        $this->assertSame(0, PatientMedication::current()->count());

        $this->actingAs($this->drUser)->delete($this->url("/medications/{$m->id}"))->assertRedirect();
        $this->assertSame(0, PatientMedication::count());
    }

    // ═══ clinical notes ═══

    public function test_clinical_note_crud_is_audited_and_doctor_is_forced_to_self(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'diagnosis', 'title' => 'Pulpitis', 'body' => '', 'noted_on' => today()->toDateString()])->assertSessionHasErrors('body');
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'bogus', 'body' => 'x', 'noted_on' => today()->toDateString()])->assertSessionHasErrors('type');

        $this->actingAs($this->drUser)->post($this->url('/notes'), [
            'type' => 'diagnosis', 'title' => 'Pulpitis', 'body' => 'Irreversible, RCT advised', 'noted_on' => today()->toDateString(), 'doctor_id' => $this->otherDr->id,
        ])->assertSessionHasNoErrors();
        $note = PatientClinicalNote::firstOrFail();
        $this->assertSame($this->dr->id, $note->doctor_id);   // a doctor cannot sign a note as somebody else
        $this->assertSame(ClinicalNoteType::Diagnosis, $note->type);
        $this->assertTrue(ActivityLog::where('subject_type', 'records_note')->where('event', 'created')->exists());

        $this->actingAs($this->drUser)->put($this->url("/notes/{$note->id}"), ['type' => 'diagnosis', 'title' => 'Pulpitis', 'body' => 'Changed my mind', 'noted_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $log = ActivityLog::where('subject_type', 'records_note')->where('event', 'updated')->firstOrFail();
        $this->assertSame('Irreversible, RCT advised', $log->old_values['body']);

        $this->actingAs($this->drUser)->delete($this->url("/notes/{$note->id}"))->assertRedirect();
        $this->assertSame(0, PatientClinicalNote::count());
        $this->assertSame(1, PatientClinicalNote::withTrashed()->count());
    }

    public function test_note_can_link_to_this_patients_visit_only(): void
    {
        $visit = Visit::where('patient_id', $this->patient->id)->firstOrFail();
        $stranger = Patient::factory()->create();
        $foreignVisit = Visit::factory()->create(['patient_id' => $stranger->id, 'doctor_id' => $this->dr->id]);

        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'visit_note', 'body' => 'ok', 'noted_on' => today()->toDateString(), 'visit_id' => $visit->id])->assertSessionHasNoErrors();
        $this->assertSame($visit->id, PatientClinicalNote::firstOrFail()->visit_id);
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'visit_note', 'body' => 'no', 'noted_on' => today()->toDateString(), 'visit_id' => $foreignVisit->id])->assertSessionHasErrors('visit_id');
    }

    public function test_only_the_author_or_admin_changes_a_note(): void
    {
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->otherDr->id]);   // the other doctor may see the patient too
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'clinical_note', 'body' => 'mine', 'noted_on' => today()->toDateString()]);
        $note = PatientClinicalNote::firstOrFail();
        $payload = ['type' => 'clinical_note', 'body' => 'hijacked', 'noted_on' => today()->toDateString()];

        $this->actingAs($this->otherDrUser)->put($this->url("/notes/{$note->id}"), $payload)->assertForbidden();
        $this->actingAs($this->otherDrUser)->delete($this->url("/notes/{$note->id}"))->assertForbidden();
        $this->assertSame('mine', $note->fresh()->body);

        $this->actingAs($this->admin)->put($this->url("/notes/{$note->id}"), ['body' => 'admin edit'] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('admin edit', $note->fresh()->body);
    }

    // ═══ prescriptions ═══

    public function test_prescription_create_update_print_delete_with_audit(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), ['prescribed_on' => today()->toDateString(), 'items' => [['drug' => '']]])->assertSessionHasErrors('items');
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), ['prescribed_on' => today()->toDateString()])->assertSessionHasErrors('items');

        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), [
            'prescribed_on' => today()->toDateString(), 'diagnosis' => 'Pulpitis', 'advice' => 'Warm saline rinses',
            'items' => [
                ['drug' => 'Amoxicillin 500', 'dosage' => '1 cap', 'frequency' => 'TDS', 'duration' => '5 days', 'instructions' => 'after food'],
                ['drug' => '', 'dosage' => 'ignored blank row'],
                ['drug' => 'Paracetamol 650', 'frequency' => 'SOS'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();   // saved as a draft: back to the editor

        $rx = PatientPrescription::with('items')->firstOrFail();
        $this->assertSame('draft', $rx->status);
        $this->assertSame($this->dr->id, $rx->doctor_id);
        $this->assertSame(['Amoxicillin 500', 'Paracetamol 650'], $rx->items->pluck('drug')->all());
        $this->assertSame([1, 2], $rx->items->pluck('position')->all());
        $created = ActivityLog::where('subject_type', 'records_prescription')->where('event', 'created')->firstOrFail();
        $this->assertSame('Amoxicillin 500', $created->new_values['items'][0]['drug']);

        $this->actingAs($this->drUser)->put($this->url("/prescriptions/{$rx->id}"), [
            'prescribed_on' => today()->toDateString(), 'items' => [['drug' => 'Ibuprofen 400', 'frequency' => 'BD']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Ibuprofen 400'], $rx->fresh()->items->pluck('drug')->all());
        $updated = ActivityLog::where('subject_type', 'records_prescription')->where('event', 'updated')->firstOrFail();
        $this->assertSame('Amoxicillin 500', $updated->old_values['items'][0]['drug']);
        $this->assertSame('Ibuprofen 400', $updated->new_values['items'][0]['drug']);

        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$rx->id}/print"))->assertOk()->assertSee('Ibuprofen 400')->assertSee('Asha Verma')->assertSee('DRAFT');

        $this->actingAs($this->drUser)->delete($this->url("/prescriptions/{$rx->id}"))->assertRedirect();
        $this->assertSame(0, PatientPrescription::count());
        $this->assertTrue(ActivityLog::where('subject_type', 'records_prescription')->where('event', 'deleted')->exists());
    }

    public function test_receptionist_cannot_prescribe_or_print(): void
    {
        $this->actingAs($this->rita)->post($this->url('/prescriptions'), ['prescribed_on' => today()->toDateString(), 'items' => [['drug' => 'X']]])->assertForbidden();
        $rx = (new PatientPrescription)->belongToPatient($this->patient);
        $rx->prescribed_on = today();
        $rx->save();
        $this->actingAs($this->rita)->get($this->url("/prescriptions/{$rx->id}/print"))->assertForbidden();
    }

    // ═══ documents (private) ═══

    public function test_document_upload_is_private_and_served_only_through_the_authorized_route(): void
    {
        $this->upload($this->drUser, null, ['title' => 'OPG X-ray', 'category' => 'imaging'])->assertSessionHasNoErrors()->assertRedirect();
        $doc = PatientDocument::firstOrFail();
        $this->assertSame('application/pdf', $doc->mime);
        $this->assertSame('report.pdf', $doc->original_name);
        $this->assertStringStartsWith('patient-records/'.$this->patient->organization_id.'/'.$this->patient->id.'/', $doc->path);
        $this->assertStringEndsWith('.pdf', $doc->path);
        Storage::disk('local')->assertExists($doc->path);
        $this->assertFalse(Storage::disk('public')->exists($doc->path));   // never on the public disk
        $this->assertArrayNotHasKey('path', $doc->toArray());

        $response = $this->actingAs($this->drUser)->get($this->url("/documents/{$doc->id}"))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $download = $this->actingAs($this->drUser)->get($this->url("/documents/{$doc->id}?download=1"))->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));

        // who opened it is on record
        $this->assertSame(1, ActivityLog::where('subject_type', 'records_document')->where('event', 'viewed')->count());
        $this->assertSame(1, ActivityLog::where('subject_type', 'records_document')->where('event', 'downloaded')->count());
        $this->assertTrue(ActivityLog::where('subject_type', 'records_document')->where('event', 'created')->exists());
    }

    public function test_document_access_is_forbidden_to_people_without_permission(): void
    {
        $this->upload($this->drUser);
        $doc = PatientDocument::firstOrFail();

        auth()->logout();
        $this->get($this->url("/documents/{$doc->id}"))->assertRedirect('/login');
        $this->actingAs($this->rita)->get($this->url("/documents/{$doc->id}"))->assertForbidden();
        $this->actingAs($this->rita)->get($this->url("/documents/{$doc->id}?download=1"))->assertForbidden();
        $this->upload($this->rita)->assertForbidden();
        $this->actingAs($this->rita)->delete($this->url("/documents/{$doc->id}"))->assertForbidden();

        // a doctor who has never treated this patient cannot read their papers either
        $this->actingAs($this->otherDrUser)->get($this->url("/documents/{$doc->id}"))->assertForbidden();
        $this->upload($this->otherDrUser)->assertForbidden();
        $this->assertSame(1, PatientDocument::count());
    }

    public function test_document_of_another_patient_cannot_be_reached_through_this_patients_url(): void
    {
        $other = Patient::factory()->create(['name' => 'Someone Else']);
        Visit::factory()->create(['patient_id' => $other->id, 'doctor_id' => $this->dr->id]);
        $this->upload($this->admin, $other);
        $doc = PatientDocument::firstOrFail();

        $this->actingAs($this->admin)->get($this->url("/documents/{$doc->id}"))->assertNotFound();
        $this->actingAs($this->admin)->delete($this->url("/documents/{$doc->id}"))->assertNotFound();
        $this->actingAs($this->admin)->get($this->url("/documents/{$doc->id}", $other))->assertOk();
    }

    public function test_document_validation_rejects_wrong_types_disguised_files_and_oversize(): void
    {
        $this->upload($this->drUser, null, ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('file');
        $this->upload($this->drUser, null, ['file' => UploadedFile::fake()->create('page.html', 10, 'text/html')])->assertSessionHasErrors('file');

        // an HTML page renamed to .pdf: the content, not the name, decides
        $path = tempnam(sys_get_temp_dir(), 'rec');
        file_put_contents($path, '<html><script>alert(1)</script></html>');
        $fake = new UploadedFile($path, 'harmless.pdf', 'application/pdf', null, true);
        $this->upload($this->drUser, null, ['file' => $fake])->assertSessionHasErrors('file');

        $this->upload($this->drUser, null, ['file' => UploadedFile::fake()->create('big.pdf', config('records.max_upload_kb') + 1, 'application/pdf')])->assertSessionHasErrors('file');
        $this->upload($this->drUser, null, ['title' => ''])->assertSessionHasErrors('title');
        $this->upload($this->drUser, null, ['category' => 'nope'])->assertSessionHasErrors('category');
        $this->actingAs($this->drUser)->post($this->url('/documents'), ['category' => 'other', 'title' => 'No file'])->assertSessionHasErrors('file');

        $this->assertSame(0, PatientDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_document_removal_is_a_soft_delete_and_only_by_uploader_or_admin(): void
    {
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->otherDr->id]);
        $this->upload($this->drUser);
        $doc = PatientDocument::firstOrFail();

        $this->actingAs($this->otherDrUser)->delete($this->url("/documents/{$doc->id}"))->assertForbidden();
        $this->actingAs($this->drUser)->delete($this->url("/documents/{$doc->id}"))->assertRedirect();
        $this->assertSame(0, PatientDocument::count());
        Storage::disk('local')->assertExists($doc->path);   // the file is kept
        $this->actingAs($this->drUser)->get($this->url("/documents/{$doc->id}"))->assertNotFound();
    }

    // ═══ the page, and what each role sees ═══

    // ═══ timeline ═══

    public function test_timeline_includes_registration_appointments_and_clinical_events_for_doctors(): void
    {
        $this->actingAs($this->drUser)->put($this->url('/profile'), ['medical_history' => 'Asthma']);
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Hypertension', 'status' => 'active']);
        $this->actingAs($this->drUser)->post($this->url('/medications'), ['name' => 'Amlodipine', 'is_current' => '1']);
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'diagnosis', 'title' => 'Caries 36', 'body' => 'deep', 'noted_on' => today()->toDateString()]);
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), ['prescribed_on' => today()->toDateString(), 'items' => [['drug' => 'Amox']]]);
        $this->upload($this->drUser, null, ['title' => 'Lab sheet']);
        app(AppointmentService::class)->book(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => '10:00', 'duration_minutes' => 15]);

        $titles = $this->actingAs($this->drUser)->get('/patients/'.$this->patient->id)->assertOk()->original->getData()['timeline']->pluck('title')->implode(' | ');
        foreach (['Registered as '.$this->patient->uhid, 'Appointment 10:00 AM', 'Medical history updated', 'Condition recorded: Hypertension', 'Medication recorded: Amlodipine', 'Diagnosis: Caries 36', 'Prescription · 1 medicine', 'Document added: Lab sheet'] as $expected) {
            $this->assertStringContainsString($expected, $titles);
        }

        // and the records page has the same story
        $this->actingAs($this->drUser)->get($this->url('?tab=timeline'))->assertOk()->assertSee('Condition recorded: Hypertension');
    }

    public function test_timeline_hides_clinical_events_from_the_front_desk(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Hypertension', 'status' => 'active']);
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'diagnosis', 'title' => 'Caries 36', 'body' => 'deep', 'noted_on' => today()->toDateString()]);
        $this->upload($this->drUser, null, ['title' => 'Lab sheet']);
        app(AppointmentService::class)->book(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => '11:00', 'duration_minutes' => 15]);

        $this->actingAs($this->rita);
        $titles = app(PatientTimeline::class)->for($this->patient)->pluck('title')->implode(' | ');
        $this->assertStringContainsString('Registered as', $titles);
        $this->assertStringContainsString('Appointment 11:00 AM', $titles);
        foreach (['Hypertension', 'Caries', 'Lab sheet'] as $secret) {
            $this->assertStringNotContainsString($secret, $titles);
        }
    }

    // ═══ front desk and the alert summary ═══

    public function test_front_desk_sees_the_alert_summary_but_not_clinical_data_or_the_record_page(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Hypertension', 'status' => 'active']);
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'clinical_note', 'body' => 'TOP SECRET OBSERVATION', 'noted_on' => today()->toDateString()]);

        $desk = $this->actingAs($this->rita)->get('/patients/'.$this->patient->id)->assertOk();
        $desk->assertSee('Medical alerts')->assertSee('Penicillin')->assertDontSee('Hypertension')->assertDontSee('TOP SECRET OBSERVATION')->assertDontSee('Medical record</a>', false);

        $doctor = $this->actingAs($this->drUser)->get('/patients/'.$this->patient->id)->assertOk();
        $doctor->assertSee('Hypertension')->assertSee('Medical record</a>', false);

        $this->actingAs($this->rita)->get($this->url())->assertForbidden();
        $this->actingAs($this->rita)->put($this->url('/profile'), ['allergies' => 'None'])->assertForbidden();
        $this->actingAs($this->rita)->post($this->url('/conditions'), ['name' => 'X', 'status' => 'active'])->assertForbidden();
        $this->actingAs($this->rita)->post($this->url('/medications'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->rita)->post($this->url('/notes'), ['type' => 'clinical_note', 'body' => 'x', 'noted_on' => today()->toDateString()])->assertForbidden();
        $this->assertSame('Penicillin', $this->patient->fresh()->allergies);
    }

    public function test_doctor_cannot_open_the_record_of_a_patient_they_have_not_treated(): void
    {
        $this->actingAs($this->otherDrUser)->get($this->url())->assertForbidden();
        $this->actingAs($this->otherDrUser)->post($this->url('/conditions'), ['name' => 'X', 'status' => 'active'])->assertForbidden();
        $this->actingAs($this->otherDrUser)->put($this->url('/profile'), ['allergies' => 'None'])->assertForbidden();
        $this->assertSame(0, PatientCondition::count());
    }

    public function test_the_record_page_shows_what_was_entered(): void
    {
        $this->actingAs($this->drUser)->put($this->url('/profile'), ['medical_history' => 'Asthma since childhood', 'family_history' => 'Father: diabetes']);
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Hypertension', 'status' => 'active']);
        $this->actingAs($this->drUser)->post($this->url('/medications'), ['name' => 'Amlodipine', 'dosage' => '5 mg', 'is_current' => '1']);
        $this->actingAs($this->drUser)->post($this->url('/notes'), ['type' => 'observation', 'title' => 'Swelling', 'body' => 'Left cheek swelling', 'noted_on' => today()->toDateString()]);
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), ['prescribed_on' => today()->toDateString(), 'items' => [['drug' => 'Amoxicillin 500']]]);
        $this->upload($this->drUser, null, ['title' => 'Blood sugar report']);

        $this->actingAs($this->drUser)->get($this->url())->assertOk()
            ->assertSee('Asthma since childhood')->assertSee('Hypertension')->assertSee('Amlodipine')->assertSee('Left cheek swelling')
            ->assertSee('Amoxicillin 500')->assertSee('Blood sugar report')->assertSee('Gingivitis')   // the visit's own diagnosis is shown too
            ->assertSee('Penicillin');
    }

    public function test_validation_errors_bring_the_dialog_back_with_the_typed_values(): void
    {
        $this->actingAs($this->drUser)->from($this->url('?tab=conditions'))->post($this->url('/conditions'), ['_modal' => 'conditionModal', '_action' => 'x', 'name' => '', 'status' => 'active', 'notes' => 'typed text'])
            ->assertRedirect($this->url('?tab=conditions'))->assertSessionHasErrors('name');
        $this->actingAs($this->drUser)->get($this->url('?tab=conditions'))->assertOk()->assertSee('Please enter the condition.')->assertSee('typed text');
    }

    // ═══ tenant and branch isolation ═══

    public function test_another_clinic_cannot_reach_the_record_or_its_documents(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/conditions'), ['name' => 'Diabetes', 'status' => 'active']);
        $this->upload($this->drUser);
        $doc = PatientDocument::firstOrFail();
        $condition = PatientCondition::firstOrFail();

        $orgB = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $orgB->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $orgB->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $patientB = $this->in($branchB, fn () => Patient::factory()->create(['name' => 'Beta Patient']));

        $this->actingAs($adminB)->get($this->url())->assertNotFound();
        $this->actingAs($adminB)->get($this->url("/documents/{$doc->id}"))->assertNotFound();
        $this->actingAs($adminB)->put($this->url('/profile'), ['allergies' => 'hacked'])->assertNotFound();
        $this->actingAs($adminB)->post($this->url('/conditions'), ['name' => 'X', 'status' => 'active'])->assertNotFound();
        // and not by borrowing their own patient's URL with our record ids
        $this->actingAs($adminB)->get($this->url("/documents/{$doc->id}", $patientB))->assertNotFound();
        $this->actingAs($adminB)->delete($this->url("/conditions/{$condition->id}", $patientB))->assertNotFound();
        $this->actingAs($adminB)->post($this->url('/notes', $patientB), ['type' => 'clinical_note', 'body' => 'x', 'noted_on' => today()->toDateString(), 'visit_id' => Visit::first()->id])->assertSessionHasErrors('visit_id');

        $this->assertSame('Penicillin', $this->patient->fresh()->allergies);
        $this->assertNotNull(PatientCondition::find($condition->id));
        // their own patient works, and its records stay theirs
        $this->actingAs($adminB)->post($this->url('/conditions', $patientB), ['name' => 'Beta condition', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame($orgB->id, PatientCondition::withoutGlobalScopes()->where('name', 'Beta condition')->value('organization_id'));
        $this->assertSame(1, PatientCondition::withoutGlobalScopes()->where('organization_id', $this->patient->organization_id)->count());
    }

    public function test_another_branch_cannot_reach_the_record_and_new_rows_take_the_patients_branch(): void
    {
        $main = Branch::main();
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->admin->branches()->syncWithoutDetaching([$north->id]);
        $this->actingAs($this->admin)->post($this->url('/conditions'), ['name' => 'Diabetes', 'status' => 'active']);
        $this->upload($this->admin);
        $doc = PatientDocument::firstOrFail();

        // working in North: the main branch's patient and everything of theirs is invisible
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => $north->id]);
        $this->actingAs($this->admin)->get($this->url())->assertNotFound();
        $this->actingAs($this->admin)->get($this->url("/documents/{$doc->id}"))->assertNotFound();
        $this->actingAs($this->admin)->post($this->url('/notes'), ['type' => 'clinical_note', 'body' => 'x', 'noted_on' => today()->toDateString()])->assertNotFound();
        $this->assertSame(0, PatientClinicalNote::withoutGlobalScopes()->count());

        // "All branches" mode: a record written for the main branch's patient is filed in the patient's branch, not the user's home branch
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => 'all']);
        $this->actingAs($this->admin)->post($this->url('/medications'), ['name' => 'Metformin'])->assertSessionHasNoErrors();
        $this->assertSame($main->id, PatientMedication::withoutGlobalScopes()->firstOrFail()->branch_id);
        $this->assertSame($main->id, PatientDocument::withoutGlobalScopes()->firstOrFail()->branch_id);
    }

    public function test_service_files_records_under_the_patients_branch_even_when_run_from_another(): void
    {
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $note = $this->in($north, fn () => app(PatientRecordService::class)->saveNote($this->patient, null, ['type' => 'clinical_note', 'body' => 'x', 'noted_on' => today()->toDateString()]));
        $this->assertSame($this->patient->branch_id, $note->branch_id);
        $this->assertSame($this->patient->organization_id, $note->organization_id);
    }
}
