<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saved prescriptions and "repeat the last one": they only pre-fill the form, hold no patient data, and stay inside the clinic. */
class PrescriptionTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private User $drUser;

    private User $otherDr;

    private User $admin;

    private Patient $patient;

    private Medicine $para;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->otherDr = User::factory()->create()->assignRole('doctor');
        $dr = Doctor::factory()->create(['user_id' => $this->drUser->id]);
        $dr2 = Doctor::factory()->create(['user_id' => $this->otherDr->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr->id]);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr2->id]);
        $this->actingAs($this->admin);
        $this->para = Medicine::create(['name' => 'Paracetamol', 'strength' => '500 mg', 'dosage_form' => 'tablet', 'unit' => 'tablet', 'is_active' => true]);
    }

    private function url(string $path = ''): string
    {
        return "/patients/{$this->patient->id}/records/prescriptions".$path;
    }

    private function rows(): array
    {
        return [['drug' => 'Paracetamol 500 mg', 'medicine_id' => $this->para->id, 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'tds', 'timing' => 'after_food', 'duration_value' => '5', 'duration_unit' => 'days', 'quantity' => '15', 'quantity_unit' => 'tablet', 'notes' => 'patient Asha is anxious', 'start_date' => today()->addDay()->toDateString()]];
    }

    private function write(array $over = [], ?User $by = null, bool $final = true)
    {
        return $this->actingAs($by ?? $this->drUser)->post($this->url(), $over + ['prescribed_on' => today()->toDateString(), 'diagnosis' => 'Viral fever', 'advice' => 'Rest and fluids', 'items' => $this->rows()] + ($final ? ['action' => 'final'] : []));
    }

    public function test_a_template_is_saved_from_the_prescription_form_without_any_patient_content(): void
    {
        $this->write(['save_template_name' => 'Viral fever'])->assertSessionHasNoErrors();
        $t = PrescriptionTemplate::firstOrFail();
        $this->assertSame('Viral fever', $t->name);
        $this->assertSame($this->drUser->id, $t->user_id);
        $this->assertFalse($t->shared);
        $this->assertSame('Viral fever', $t->diagnosis);
        $this->assertSame('Rest and fluids', $t->advice);
        $this->assertCount(1, $t->items);
        $this->assertSame('Paracetamol 500 mg', $t->items[0]['drug']);
        $this->assertSame('15', (string) (int) $t->items[0]['quantity']);
        $this->assertStringNotContainsString('Asha', json_encode($t->items), 'a patient note was copied into a template');
        $this->assertArrayNotHasKey('notes', $t->items[0]);
        $this->assertArrayNotHasKey('start_date', $t->items[0]);
        $this->assertSame(1, ActivityLog::where('subject_type', 'prescription_template')->where('event', 'created')->count());
        $this->assertSame(1, PatientPrescription::count(), 'saving a template created another prescription');
    }

    public function test_a_template_name_is_required_to_be_unique_per_owner_and_blank_means_no_template(): void
    {
        $this->write(['save_template_name' => 'Cold'])->assertSessionHasNoErrors();
        $this->write(['save_template_name' => ' cold '])->assertSessionHasErrors('save_template_name');   // spacing and capital letters do not make a new name (same on every database)
        $this->write(['save_template_name' => 'Cold'])->assertSessionHasErrors('save_template_name');
        $this->write(['save_template_name' => 'Cold with cough'])->assertSessionHasNoErrors();
        $before = PrescriptionTemplate::count();
        $this->write(['save_template_name' => ''])->assertSessionHasNoErrors();
        $this->assertSame($before, PrescriptionTemplate::count());
        $this->write(['save_template_name' => 'Cold'], $this->otherDr)->assertSessionHasNoErrors();   // another doctor may use the same name
    }

    public function test_starting_from_a_template_prefills_the_form_and_saves_nothing(): void
    {
        $this->write(['save_template_name' => 'Viral fever'])->assertSessionHasNoErrors();
        $t = PrescriptionTemplate::firstOrFail();
        $prescriptions = PatientPrescription::count();

        $page = $this->actingAs($this->drUser)->get($this->url("/create?template={$t->id}"))->assertOk();
        $page->assertSee('Started from your template', false)->assertSee('Paracetamol 500 mg')->assertSee('Rest and fluids')->assertSee('Viral fever');
        $this->assertSame($prescriptions, PatientPrescription::count(), 'opening a template saved a prescription');
        $this->actingAs($this->drUser)->get($this->url('/create'))->assertOk()->assertSee('Start faster')->assertSee('Viral fever');
    }

    public function test_a_switched_off_medicine_loses_its_link_but_keeps_its_name(): void
    {
        $this->write(['save_template_name' => 'Viral fever'])->assertSessionHasNoErrors();
        $t = PrescriptionTemplate::firstOrFail();
        $this->para->update(['is_active' => false]);
        $items = app(\App\Services\PrescriptionTemplateService::class)->prefill((array) $t->items);
        $this->assertSame('Paracetamol 500 mg', $items[0]['drug']);
        $this->assertNull($items[0]['medicine_id']);
        $this->actingAs($this->drUser)->get($this->url("/create?template={$t->id}"))->assertOk()->assertSee('Paracetamol 500 mg');
    }

    public function test_templates_are_private_until_shared_and_never_cross_clinics(): void
    {
        $this->write(['save_template_name' => 'Mine only'])->assertSessionHasNoErrors();
        $t = PrescriptionTemplate::firstOrFail();
        $this->flushSession();   // the "Saved as the template" message belongs to the first doctor's session, not to the next page

        $this->actingAs($this->otherDr)->get($this->url('/create'))->assertOk()->assertDontSee('Mine only');
        $this->actingAs($this->otherDr)->get($this->url("/create?template={$t->id}"))->assertOk()->assertDontSee('Started from your template');   // not visible: ignored
        $this->actingAs($this->otherDr)->post("/prescription-templates/{$t->id}/share")->assertForbidden();
        $this->actingAs($this->otherDr)->delete("/prescription-templates/{$t->id}")->assertForbidden();

        $this->actingAs($this->drUser)->post("/prescription-templates/{$t->id}/share")->assertRedirect();
        $this->assertTrue($t->fresh()->shared);
        $this->actingAs($this->otherDr)->get($this->url('/create'))->assertOk()->assertSee('Mine only')->assertSee('shared');
        $this->actingAs($this->otherDr)->get('/prescription-templates')->assertOk()->assertSee('Mine only');

        // another clinic never sees it, shared or not
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $drB = User::factory()->create(['organization_id' => $b->id])->assignRole('doctor');
        $drB->branches()->attach($branchB->id);
        $this->actingAs($drB)->get('/prescription-templates')->assertOk()->assertDontSee('Mine only');
        $this->actingAs($drB)->post("/prescription-templates/{$t->id}/share")->assertNotFound();
        $this->actingAs($drB)->delete("/prescription-templates/{$t->id}")->assertNotFound();
        $this->assertNotNull($t->fresh());
    }

    public function test_the_owner_or_the_admin_can_delete_a_template_and_written_prescriptions_stay(): void
    {
        $this->write(['save_template_name' => 'A'])->assertSessionHasNoErrors();
        $this->write(['save_template_name' => 'B'], $this->otherDr)->assertSessionHasNoErrors();
        [$a, $b] = [PrescriptionTemplate::where('name', 'A')->firstOrFail(), PrescriptionTemplate::where('name', 'B')->firstOrFail()];
        $prescriptions = PatientPrescription::count();

        $this->actingAs($this->drUser)->delete("/prescription-templates/{$a->id}")->assertRedirect();
        $this->assertNull(PrescriptionTemplate::find($a->id));
        $this->actingAs($this->admin)->post("/prescription-templates/{$b->id}/share")->assertRedirect();   // not shared yet, so the admin cannot even see it: refused
        $this->assertNotNull(PrescriptionTemplate::find($b->id));
        $this->assertSame($prescriptions, PatientPrescription::count(), 'deleting a template removed a prescription');
    }

    public function test_repeat_the_last_prescription_prefills_from_the_latest_issued_one_only(): void
    {
        $this->actingAs($this->drUser)->get($this->url('/create'))->assertOk()->assertDontSee('Repeat the last prescription');   // nothing issued yet
        $this->write([], null, false)->assertSessionHasNoErrors();   // a draft does not count
        $this->actingAs($this->drUser)->get($this->url('/create?repeat=1'))->assertOk()->assertDontSee('Copied from the prescription');

        $this->write(['diagnosis' => 'Pharyngitis'])->assertSessionHasNoErrors();
        $count = PatientPrescription::count();
        $page = $this->actingAs($this->drUser)->get($this->url('/create'))->assertOk()->assertSee('Repeat the last prescription');
        $page = $this->actingAs($this->drUser)->get($this->url('/create?repeat=1'))->assertOk();
        $page->assertSee('Copied from the prescription of', false)->assertSee('Paracetamol 500 mg')->assertSee('Pharyngitis')->assertSee('Rest and fluids');
        $this->assertSame($count, PatientPrescription::count(), 'repeating saved a prescription');
    }

    public function test_only_people_who_may_prescribe_reach_the_templates(): void
    {
        $rita = User::factory()->create()->assignRole('receptionist');
        $this->actingAs($rita)->get('/prescription-templates')->assertForbidden();
        $this->actingAs($this->drUser)->get('/prescription-templates')->assertOk();
    }
}
