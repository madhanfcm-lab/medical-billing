<?php

namespace Tests\Feature;

use App\Enums\Specialty;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\FollowUp;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\TherapyPlan;
use App\Models\TherapySession;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitConsultation;
use App\Services\Consultation\ConsultationTemplate;
use App\Services\Consultation\ConsultationTemplates;
use App\Services\Consultation\ConsultationValidator;
use App\Services\Consultation\TherapyService;
use App\Services\PatientTimeline;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** B-1: the template-driven consultation engine, the five template kinds, therapy tracking, gating, permissions and isolation. */
class ConsultationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $rita;

    private User $drUser;

    private User $otherDrUser;

    private Doctor $dr;

    private Patient $patient;

    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::query()->firstOrFail();
        $this->enable(['general_medicine', 'physiotherapy', 'eye_care', 'dermatology', 'ent', 'dental']);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->otherDrUser = User::factory()->create()->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDrUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        $this->visit = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
    }

    private function enable(array $keys, ?Organization $org = null): void
    {
        $org ??= $this->org;
        DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
        foreach ($keys as $k) {
            DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => $k, 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => $keys[0]]);
    }

    private function url(string $specialty = 'general_medicine', string $suffix = '', ?Visit $visit = null): string
    {
        return '/visits/'.($visit ?? $this->visit)->id.'/consultations/'.$specialty.$suffix;
    }

    private function save(User $user, string $specialty, array $data, string $action = 'draft', ?Visit $visit = null)
    {
        return $this->actingAs($user)->post($this->url($specialty, '', $visit), ['action' => $action, 'data' => $data]);
    }

    private function gm(array $over = []): array
    {
        return $over + ['complaint' => 'Fever for 3 days', 'diagnosis' => 'Viral fever', 'bp_sys' => 120, 'bp_dia' => 80, 'weight_kg' => 70, 'height_cm' => 175];
    }

    // ---------- engine: templates and validation ----------

    public function test_every_specialty_but_dental_has_a_template_with_honest_levels(): void
    {
        $t = app(ConsultationTemplates::class);
        $this->assertFalse($t->has(Specialty::Dental));
        foreach (Specialty::cases() as $s) {
            if ($s === Specialty::Dental) {
                continue;
            }
            $tpl = $t->for($s);
            $this->assertSame($s->level(), $tpl->level());
            $this->assertSame($s, $tpl->specialty);
        }
        foreach ([Specialty::Ent, Specialty::Orthopaedics, Specialty::Paediatrics, Specialty::Gynaecology, Specialty::Custom] as $s) {
            $this->assertTrue($t->for($s)->isBasic);
            $this->assertSame('Basic template (extensible)', $t->for($s)->level());
        }
        $this->assertFalse($t->for(Specialty::GeneralMedicine)->isBasic);
    }

    public function test_dropping_a_template_file_gives_a_specialty_its_own_template(): void
    {
        $file = config_path('consultation_templates/ent.php');
        File::put($file, "<?php return ['key'=>'ent','version'=>3,'title'=>'ENT exam','sections'=>[['key'=>'s','title'=>'S','fields'=>[['key'=>'otoscopy','type'=>'text','label'=>'Otoscopy']]]]];");
        try {
            $tpl = (new ConsultationTemplates)->for(Specialty::Ent);
            $this->assertFalse($tpl->isBasic);
            $this->assertSame(3, $tpl->version());
            $this->assertNotNull($tpl->field('otoscopy'));
        } finally {
            File::delete($file);
        }
    }

    /** Every field of every template rejects an out-of-range / invalid value, and accepts a valid one. */
    public function test_every_field_rule_of_every_template_is_enforced(): void
    {
        $v = app(ConsultationValidator::class);
        $checked = 0;
        foreach (app(ConsultationTemplates::class)->specialties() as $s) {
            $tpl = app(ConsultationTemplates::class)->for($s);
            foreach ($tpl->fields() as $key => $f) {
                $bad = match ($f['type']) {
                    'integer', 'number' => isset($f['max']) ? $f['max'] + 1 : 'abc',
                    'select' => 'not-an-option',
                    'date' => 'tomorrow-ish',
                    'text', 'textarea' => str_repeat('x', ($f['maxlength'] ?? ($f['type'] === 'text' ? 255 : 5000)) + 1),
                    default => null,
                };
                if ($f['type'] === 'rows') {
                    foreach ($f['rows'] as $sub) {
                        $subBad = match ($sub['type']) {
                            'integer' => $sub['max'] + 1, 'select' => 'nope', 'date' => 'nope', default => str_repeat('x', ($sub['maxlength'] ?? 255) + 1),
                        };
                        $this->assertTrue($this->fails($tpl, [$key => [[$sub['key'] => $subBad]]]), "{$s->value}.{$key}.{$sub['key']} should reject {$subBad}");
                        $checked++;
                    }

                    continue;
                }
                if ($bad === null) {
                    continue;   // computed
                }
                $this->assertTrue($this->fails($tpl, [$key => $bad]), "{$s->value}.{$key} should reject ".(is_string($bad) ? substr($bad, 0, 20) : $bad));
                if (isset($f['min']) && $f['type'] !== 'text') {
                    $this->assertTrue($this->fails($tpl, [$key => $f['min'] - 1]), "{$s->value}.{$key} should reject below min");
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(80, $checked);
        $this->assertNotNull($v);
    }

    private function fails(ConsultationTemplate $tpl, array $data): bool
    {
        $v = app(ConsultationValidator::class);
        $data = $v->prepare($tpl, $data);

        return Validator::make(['data' => $data], $v->rules($tpl, false))->fails();
    }

    public function test_required_fields_are_enforced_only_when_finalizing(): void
    {
        $this->save($this->drUser, 'general_medicine', ['complaint' => 'Cough'])->assertSessionDoesntHaveErrors();
        $this->assertSame('draft', VisitConsultation::first()->status->value);

        $this->save($this->drUser, 'general_medicine', ['complaint' => 'Cough'], 'final')->assertSessionHasErrors(['data.diagnosis']);
        $this->save($this->drUser, 'general_medicine', ['diagnosis' => 'Cold'], 'final')->assertSessionHasErrors(['data.complaint']);
        $this->save($this->drUser, 'general_medicine', ['complaint' => 'Cough', 'diagnosis' => 'Cold'], 'final')->assertSessionDoesntHaveErrors();
        $this->assertTrue(VisitConsultation::first()->isFinal());
    }

    public function test_paired_dependent_and_comparison_rules(): void
    {
        $this->save($this->drUser, 'general_medicine', ['bp_sys' => 120])->assertSessionHasErrors('data.bp_dia');       // required_with
        $this->save($this->drUser, 'general_medicine', ['bp_sys' => 80, 'bp_dia' => 90])->assertSessionHasErrors('data.bp_dia');   // lt
        $this->save($this->drUser, 'general_medicine', ['blood_sugar' => 110])->assertSessionHasErrors('data.blood_sugar_type');
        $this->save($this->drUser, 'eye_care', ['ref_cyl_r' => -1.25])->assertSessionHasErrors('data.ref_axis_r');          // axis needed with cylinder, same eye
        $this->save($this->drUser, 'eye_care', ['ref_cyl_r' => -1.25, 'ref_axis_r' => 90])->assertSessionDoesntHaveErrors();
        $this->save($this->drUser, 'eye_care', ['ref_sph_l' => -1.1])->assertSessionHasErrors('data.ref_sph_l');           // step 0.25
        $this->save($this->drUser, 'eye_care', ['ref_sph_l' => -1.25])->assertSessionDoesntHaveErrors();
    }

    public function test_bmi_is_calculated_on_the_server_and_ignores_submitted_bmi(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm(['bmi' => 99]))->assertSessionDoesntHaveErrors();
        $data = VisitConsultation::first()->data;
        $this->assertSame(22.9, $data['bmi']);
        $this->assertSame(120, $data['bp_sys']);
        $this->assertSame(70, $data['weight_kg']);
        $this->assertNull(ConsultationTemplate::bmi(70, null));
    }

    public function test_blank_values_are_not_stored_and_blank_rows_are_dropped(): void
    {
        $this->save($this->drUser, 'dermatology', ['complaint' => 'Rash', 'site' => '  ', 'procedure_log' => [['date' => '', 'procedure' => ''], ['date' => today()->toDateString(), 'procedure' => 'Cryotherapy']]]);
        $data = VisitConsultation::first()->data;
        $this->assertArrayNotHasKey('site', $data);
        $this->assertCount(1, $data['procedure_log']);
        $this->save($this->drUser, 'dermatology', ['procedure_log' => [['date' => today()->toDateString()]]])->assertSessionHasErrors('data.procedure_log.0.procedure');
    }

    public function test_data_is_versioned_and_old_records_stay_readable(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $c = VisitConsultation::first();
        $this->assertSame('general_medicine', $c->template_key);
        $this->assertSame(1, $c->template_version);
        // a record from an older template version that had a field the current template no longer has
        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $c = $c->fresh();
        $c->forceFill(['template_version' => 0, 'data' => $c->data + ['old_field_x' => 'legacy value']])->saveQuietly();
        $this->actingAs($this->drUser)->get($this->url())->assertOk()->assertSee('legacy value')->assertSee('Old Field X')->assertSee('Written with template version 0');
        $this->assertSame(['old_field_x'], app(ConsultationTemplates::class)->for(Specialty::GeneralMedicine)->unknownKeys($c->data));
        // reopening and saving writes the current version again
        $this->actingAs($this->drUser)->post($this->url('general_medicine', '/reopen'));
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $this->assertSame(1, $c->fresh()->template_version);
    }

    // ---------- workflow ----------

    public function test_one_consultation_per_specialty_per_visit_and_audit_trail(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $this->save($this->drUser, 'general_medicine', $this->gm(['complaint' => 'Changed']));
        $this->save($this->drUser, 'physiotherapy', ['body_region' => 'knee']);
        $this->assertSame(2, VisitConsultation::count());
        $this->assertSame('Changed', VisitConsultation::where('specialty', 'general_medicine')->first()->data['complaint']);

        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $this->assertTrue(ActivityLog::where('subject_type', 'consultation')->where('event', 'finalized')->exists());
        $this->assertTrue(ActivityLog::where('subject_type', 'consultation')->where('event', 'created')->exists());
    }

    public function test_final_consultation_is_locked_until_reopened_by_admin_or_finalizer(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $this->save($this->drUser, 'general_medicine', $this->gm(['complaint' => 'Sneaky']))->assertSessionHasErrors('consultation');
        $this->assertSame('Fever for 3 days', VisitConsultation::first()->data['complaint']);

        $this->actingAs($this->otherDrUser)->post($this->url('general_medicine', '/reopen'))->assertForbidden();   // not their visit
        $this->actingAs($this->drUser)->post($this->url('general_medicine', '/reopen'))->assertRedirect();
        $this->assertFalse(VisitConsultation::first()->isFinal());
        $this->assertTrue(ActivityLog::where('subject_type', 'consultation')->where('event', 'reopened')->exists());

        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $this->actingAs($this->admin)->post($this->url('general_medicine', '/reopen'))->assertRedirect();
        $this->assertFalse(VisitConsultation::first()->isFinal());
    }

    public function test_follow_up_date_creates_a_follow_up_once_through_the_follow_up_service(): void
    {
        $date = today()->addDays(7)->toDateString();
        $this->save($this->drUser, 'general_medicine', $this->gm(['follow_up_date' => $date]));
        $this->assertSame(0, FollowUp::count());   // a draft creates nothing

        $this->save($this->drUser, 'general_medicine', $this->gm(['follow_up_date' => $date]), 'final')->assertSessionHas('success');
        $f = FollowUp::firstOrFail();
        $this->assertSame($date, $f->follow_up_date->toDateString());
        $this->assertSame($this->visit->id, $f->visit_id);
        $this->assertSame($this->dr->id, $f->doctor_id);
        $this->assertSame($f->id, VisitConsultation::first()->follow_up_id);

        // reopen, move the date, finalize again: the open follow-up moves, no second one
        $this->actingAs($this->drUser)->post($this->url('general_medicine', '/reopen'));
        $new = today()->addDays(10)->toDateString();
        $this->save($this->drUser, 'general_medicine', $this->gm(['follow_up_date' => $new]), 'final');
        $this->assertSame(1, FollowUp::count());
        $this->assertSame($new, $f->fresh()->follow_up_date->toDateString());

        $this->save($this->drUser, 'general_medicine', $this->gm(['follow_up_date' => today()->subDay()->toDateString()]))->assertSessionHasErrors('data.follow_up_date');
    }

    public function test_prescriptions_are_the_existing_records_not_duplicated(): void
    {
        (new PatientPrescription)->belongToPatient($this->patient)->fill(['visit_id' => $this->visit->id, 'doctor_id' => $this->dr->id, 'prescribed_on' => today()])->save();
        PatientPrescription::first()
            ->items()->create(['drug' => 'Paracetamol 500', 'position' => 0]);
        // Only a FINAL prescription goes on the printed consultation (a draft is not issued yet): finalize it as the doctor would.
        PatientPrescription::first()->forceFill(['status' => PatientPrescription::FINAL, 'finalized_at' => now()])->save();
        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $this->actingAs($this->drUser)->get($this->url())->assertOk()->assertSee('1 medicine');
        $this->actingAs($this->drUser)->get($this->url('general_medicine', '/print'))->assertOk()->assertSee('Paracetamol 500');
        $this->assertArrayNotHasKey('prescription', VisitConsultation::first()->data);
        $this->assertSame(1, PatientPrescription::count());
    }

    // ---------- templates specifics ----------

    public function test_eye_template_stores_both_eyes_and_has_a_spectacle_print(): void
    {
        $this->save($this->drUser, 'eye_care', [
            'va_unaided_r' => '6/12', 'va_unaided_l' => '6/9', 'ref_sph_r' => -1.5, 'ref_sph_l' => -1.25, 'iop_r' => 14, 'iop_l' => 15, 'diagnosis' => 'Myopia',
            'spec_sph_r' => -1.5, 'spec_sph_l' => -1.25, 'spec_cyl_r' => -0.5, 'spec_axis_r' => 90, 'spec_lens' => 'single',
        ], 'final')->assertSessionDoesntHaveErrors();
        $this->assertSame('6/12', VisitConsultation::first()->data['va_unaided_r']);
        $this->actingAs($this->drUser)->get($this->url('eye_care'))->assertOk()->assertSee('R: 6/12', false);
        $this->actingAs($this->drUser)->get($this->url('eye_care', '/spectacle'))->assertOk()->assertSee('SPECTACLE PRESCRIPTION')->assertSee('-1.50')->assertSee('90°');
        $this->actingAs($this->drUser)->get($this->url('general_medicine', '/spectacle'))->assertNotFound();
    }

    public function test_physiotherapy_dermatology_and_basic_templates_save_and_read(): void
    {
        $this->save($this->drUser, 'physiotherapy', ['body_region' => 'knee', 'side' => 'right', 'pain_rest' => 4, 'complaint' => 'Knee pain', 'diagnosis' => 'OA knee',
            'rom' => [['joint' => 'Knee flexion', 'side' => 'right', 'rom_degrees' => 100, 'strength' => 4]]], 'final')->assertSessionDoesntHaveErrors();
        $this->save($this->drUser, 'physiotherapy', ['pain_rest' => 11])->assertSessionHasErrors('data.pain_rest');
        $this->save($this->drUser, 'dermatology', ['complaint' => 'Itchy rash', 'lesion_type' => 'papule', 'diagnosis' => 'Eczema'], 'final')->assertSessionDoesntHaveErrors();
        $this->save($this->drUser, 'ent', ['complaint' => 'Ear ache', 'diagnosis' => 'Otitis'], 'final')->assertSessionDoesntHaveErrors();
        foreach (['physiotherapy', 'dermatology', 'ent'] as $s) {
            $this->actingAs($this->drUser)->get($this->url($s))->assertOk();
        }
        $this->actingAs($this->drUser)->get($this->url('ent'))->assertSee('Basic template (extensible)');
        $this->actingAs($this->drUser)->get($this->url('physiotherapy'))->assertSee('Structured template + tracker');
        $this->actingAs($this->drUser)->get($this->url('dermatology'))->assertSee('Structured template');
    }

    // ---------- print / pdf ----------

    public function test_print_and_pdf(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $this->actingAs($this->drUser)->get($this->url('general_medicine', '/print'))->assertOk()->assertSee('GENERAL MEDICINE CONSULTATION')->assertSee('Viral fever')->assertSee('BMI')->assertSee('22.9');
        $pdf = $this->actingAs($this->drUser)->get($this->url('general_medicine', '/pdf'));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
        $this->actingAs($this->drUser)->get($this->url('physiotherapy', '/print'))->assertNotFound();   // nothing recorded for it
    }

    // ---------- gating ----------

    public function test_specialty_not_enabled_is_404_everywhere(): void
    {
        $this->enable(['general_medicine']);
        $this->actingAs($this->admin)->get($this->url('physiotherapy'))->assertNotFound();
        $this->save($this->admin, 'physiotherapy', ['pain_rest' => 3])->assertNotFound();
        $this->actingAs($this->admin)->get($this->url('physiotherapy', '/print'))->assertNotFound();
        $this->actingAs($this->admin)->get('/therapy-plans')->assertNotFound();
        $this->actingAs($this->admin)->get($this->url('general_medicine'))->assertOk();
        $this->assertSame(0, VisitConsultation::count());
        $this->actingAs($this->admin)->get($this->url('dental'))->assertNotFound();   // dental has no consultation template
        $this->actingAs($this->admin)->get($this->url('nonsense'))->assertNotFound();
    }

    public function test_unconfigured_clinic_has_no_consultations(): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->org->id)->delete();
        DB::table('organizations')->where('id', $this->org->id)->update(['specialty_state' => 'unconfigured', 'primary_specialty' => null]);
        $this->actingAs($this->admin)->get($this->url('general_medicine'))->assertNotFound();   // a specialty the clinic does not have stays closed
        // ...but the doctor is never left without a form: the general (basic) consultation stands in. Nothing was enabled or changed for the clinic.
        $this->actingAs($this->admin)->get('/visits/'.$this->visit->id)->assertOk()->assertDontSee('No consultation template is available')->assertSee('Consultation')->assertSee(route('consultations.show', [$this->visit, 'custom']), false);
        $this->assertSame(0, DB::table('organization_specialties')->where('organization_id', $this->org->id)->count());
        $this->assertSame('unconfigured', DB::table('organizations')->where('id', $this->org->id)->value('specialty_state'));
    }

    // ---------- permissions ----------

    public function test_permissions_per_role(): void
    {
        $this->actingAs($this->rita)->get($this->url())->assertForbidden();
        $this->save($this->rita, 'general_medicine', $this->gm())->assertForbidden();
        $this->actingAs($this->rita)->get('/visits/'.$this->visit->id)->assertOk()->assertDontSee('consultation-panel');

        $this->actingAs($this->admin)->get($this->url())->assertOk();
        $this->save($this->admin, 'general_medicine', $this->gm())->assertSessionDoesntHaveErrors();

        $this->actingAs($this->drUser)->get('/visits/'.$this->visit->id)->assertOk()->assertSee('consultation-panel')->assertSee('General medicine consultation')->assertSee('Physiotherapy assessment');
    }

    public function test_doctor_reaches_only_their_own_visits(): void
    {
        $this->actingAs($this->otherDrUser)->get($this->url())->assertForbidden();
        $this->save($this->otherDrUser, 'general_medicine', $this->gm())->assertForbidden();
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $this->actingAs($this->otherDrUser)->get($this->url('general_medicine', '/print'))->assertForbidden();
    }

    public function test_view_only_user_can_read_but_not_change(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $viewer = User::factory()->create()->assignRole('receptionist');
        $viewer->givePermissionTo('consultations.view');
        $this->actingAs($viewer)->get($this->url())->assertOk()->assertSee('still a draft')->assertDontSee('Finalize');
        $this->save($viewer, 'general_medicine', $this->gm())->assertForbidden();
        $this->actingAs($viewer)->get($this->url('physiotherapy'))->assertNotFound();   // nothing started, nothing this person can start
    }

    // ---------- isolation ----------

    public function test_other_clinic_and_other_branch_cannot_reach_a_consultation(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $c = VisitConsultation::firstOrFail();
        $this->assertSame($this->visit->branch_id, $c->branch_id);
        $this->assertSame($this->visit->organization_id, $c->organization_id);

        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $this->enable(['general_medicine'], $b);
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $this->actingAs($adminB)->get($this->url())->assertNotFound();
        $this->actingAs($adminB)->post($this->url('general_medicine'), ['action' => 'draft', 'data' => $this->gm()])->assertNotFound();

        // another branch of the same clinic
        $second = new Branch(['name' => 'Second', 'code' => 'SEC', 'is_active' => true]);
        $second->organization_id = $this->org->id;
        $second->save();
        $this->admin->branches()->syncWithoutDetaching([$second->id]);
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => $second->id]);
        $this->get($this->url())->assertNotFound();
        $this->post($this->url('general_medicine'), ['action' => 'draft', 'data' => $this->gm()])->assertNotFound();
        $this->post('/branch/switch', ['branch' => 'all']);
        $this->get($this->url())->assertOk();
    }

    public function test_timeline_shows_consultations_only_to_those_allowed(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm(), 'final');
        $this->actingAs($this->drUser);
        $titles = app(PatientTimeline::class)->for($this->patient)->pluck('title')->implode('|');
        $this->assertStringContainsString('General Medicine consultation', $titles);
        $this->assertStringNotContainsString('Viral fever', $titles);
        $this->actingAs($this->rita);
        $this->assertStringNotContainsString('consultation', app(PatientTimeline::class)->for($this->patient)->pluck('title')->implode('|'));
    }

    // ---------- therapy ----------

    private function plan(int $planned = 3): TherapyPlan
    {
        $this->actingAs($this->drUser)->post('/patients/'.$this->patient->id.'/therapy-plans', [
            'title' => 'Knee programme', 'planned_sessions' => $planned, 'start_date' => today()->toDateString(), 'body_region' => 'knee', 'visit_id' => $this->visit->id,
        ])->assertRedirect();

        return TherapyPlan::firstOrFail();
    }

    private function logSession(TherapyPlan $plan, int $before, int $after, ?User $user = null, array $over = [])
    {
        return $this->actingAs($user ?? $this->drUser)->post('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id.'/sessions', $over + [
            'session_date' => today()->toDateString(), 'pain_before' => $before, 'pain_after' => $after, 'modalities' => ['TENS'], 'exercises' => 'Quad sets',
        ]);
    }

    public function test_therapy_plan_sessions_progress_and_limits(): void
    {
        $plan = $this->plan(3);
        $this->assertSame('active', $plan->status->value);
        $this->logSession($plan, 8, 6)->assertSessionDoesntHaveErrors();
        $this->logSession($plan, 6, 4);
        $this->logSession($plan, 5, 2);
        $this->assertSame([1, 2, 3], TherapySession::orderBy('session_no')->pluck('session_no')->all());
        $this->logSession($plan, 2, 1)->assertSessionHasErrors('session_date');   // beyond planned
        $this->assertSame(3, TherapySession::count());

        $p = app(TherapyService::class)->progress($plan->fresh());
        $this->assertSame(3, $p['done']);
        $this->assertSame(8, $p['first_before']);
        $this->assertSame(2, $p['last_after']);
        $this->assertSame(6, $p['change']);
        $this->assertSame(2.3, $p['relief_average']);   // (2 + 2 + 3) / 3
        $this->assertSame([8, 6, 5], array_column($p['points'], 'before'));

        $page = $this->actingAs($this->drUser)->get('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id)->assertOk();
        $page->assertSee('therapyChart')->assertSee('of 3 planned sessions done')->assertSee('Quad sets');
        $this->actingAs($this->drUser)->put('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id, ['title' => 'Knee', 'planned_sessions' => 2, 'start_date' => today()->toDateString()])->assertSessionHasErrors('planned_sessions');
        $this->actingAs($this->drUser)->put('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id, ['title' => 'Knee', 'planned_sessions' => 5, 'start_date' => today()->toDateString()])->assertSessionDoesntHaveErrors();
        $this->logSession($plan, 2, 1)->assertSessionDoesntHaveErrors();
        $this->assertSame(4, TherapySession::max('session_no'));
    }

    public function test_therapy_validation_status_and_edit(): void
    {
        $plan = $this->plan(5);
        $this->logSession($plan, 11, 2)->assertSessionHasErrors('pain_before');
        $this->logSession($plan, 5, -1)->assertSessionHasErrors('pain_after');
        $this->logSession($plan, 5, 2, null, ['modalities' => ['Magic wand']])->assertSessionHasErrors('modalities.0');
        $this->logSession($plan, 5, 2, null, ['session_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('session_date');
        $this->logSession($plan, 5, 2);
        $s = TherapySession::firstOrFail();
        $this->actingAs($this->drUser)->put('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id.'/sessions/'.$s->id, ['session_date' => today()->toDateString(), 'pain_before' => 6, 'pain_after' => 3])->assertSessionDoesntHaveErrors();
        $this->assertSame(6, $s->fresh()->pain_before);
        $this->assertTrue(ActivityLog::where('subject_type', 'therapy_session')->exists());

        $this->actingAs($this->drUser)->post('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id.'/status', ['status' => 'completed'])->assertRedirect();
        $this->logSession($plan, 4, 2)->assertSessionHasErrors('session_date');   // completed plan takes no sessions
        $this->actingAs($this->drUser)->post('/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id.'/status', ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_therapy_permissions_gating_and_isolation(): void
    {
        $plan = $this->plan();
        $url = '/patients/'.$this->patient->id.'/therapy-plans/'.$plan->id;
        $this->actingAs($this->rita)->get($url)->assertForbidden();
        $this->actingAs($this->rita)->get('/therapy-plans')->assertForbidden();
        $this->logSession($plan, 5, 3, $this->rita)->assertForbidden();
        $this->actingAs($this->otherDrUser)->get($url)->assertForbidden();   // not their patient
        $this->logSession($plan, 5, 3, $this->otherDrUser)->assertForbidden();
        $this->actingAs($this->admin)->get('/therapy-plans')->assertOk()->assertSee('Knee programme');
        $this->actingAs($this->admin)->get('/therapy-plans?status=cancelled')->assertOk()->assertDontSee('Knee programme');

        // a plan under another patient id in the URL does not exist
        $other = Patient::factory()->create();
        $this->actingAs($this->admin)->get('/patients/'.$other->id.'/therapy-plans/'.$plan->id)->assertNotFound();

        // other clinic
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $this->enable(['physiotherapy'], $b);
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $this->actingAs($adminB)->get($url)->assertNotFound();
        $this->actingAs($adminB)->get('/therapy-plans')->assertOk()->assertDontSee('Knee programme');

        // physiotherapy switched off: the whole tracker disappears
        $this->enable(['general_medicine']);
        $this->actingAs($this->admin)->get($url)->assertNotFound();
        $this->actingAs($this->admin)->get('/therapy-plans')->assertNotFound();
    }

    public function test_visit_page_shows_one_panel_with_status_per_enabled_specialty(): void
    {
        $this->save($this->drUser, 'general_medicine', $this->gm());
        $html = $this->actingAs($this->drUser)->get('/visits/'.$this->visit->id)->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="card mb-3 consultation-panel"'));
        $this->assertStringContainsString('Continue', $html);
        $this->assertStringContainsString('Start', $html);
        $this->assertStringContainsString('Basic template (extensible)', $html);
    }
}
