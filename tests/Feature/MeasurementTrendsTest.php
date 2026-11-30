<?php

namespace Tests\Feature;

use App\Enums\DocumentCategory;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Services\MeasurementHistory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The "Trends" tab: measurements over time read from final consultations, shown as numbers only. */
class MeasurementTrendsTest extends TestCase
{
    use RefreshDatabase;

    private User $drUser;

    private Doctor $dr;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $org = Organization::query()->firstOrFail();
        DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
        DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => 'general_medicine', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['user_id' => $this->drUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
    }

    private function visit(int $daysAgo): Visit
    {
        return Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id, 'visit_date' => today()->subDays($daysAgo)]);
    }

    private function consult(Visit $v, array $data, string $action = 'final')
    {
        return $this->actingAs($this->drUser)->post("/visits/{$v->id}/consultations/general_medicine", ['action' => $action, 'data' => $data + ['complaint' => 'Review', 'diagnosis' => 'Hypertension']])->assertSessionHasNoErrors();
    }

    public function test_values_from_final_consultations_become_a_history_oldest_first(): void
    {
        $this->consult($this->visit(60), ['bp_sys' => 150, 'bp_dia' => 95, 'weight_kg' => 82, 'blood_sugar' => 140, 'blood_sugar_type' => 'fasting']);
        $this->consult($this->visit(30), ['bp_sys' => 142, 'bp_dia' => 90, 'weight_kg' => 80.5]);
        $this->consult($this->visit(0), ['bp_sys' => 132, 'bp_dia' => 84, 'weight_kg' => 79]);

        $by = collect(app(MeasurementHistory::class)->for($this->patient))->keyBy('key');
        $this->assertSame(['bp', 'weight', 'blood_sugar'], $by->keys()->all());   // only what exists, in the configured order
        $this->assertSame(['150/95', '142/90', '132/84'], array_column($by['bp']['points'], 'text'));
        $this->assertSame('132/84', $by['bp']['latest']['text']);
        $this->assertSame(['delta' => -10.0, 'direction' => 'down'], $by['bp']['change']);
        $this->assertSame('fasting', $by['blood_sugar']['points'][0]['note']);
        $this->assertNull($by['blood_sugar']['change'], 'one reading has no change');
        $this->assertSame([82.0, 80.5, 79.0], array_map(fn ($p) => $p['values'][0], $by['weight']['points']));
    }

    public function test_drafts_and_other_patients_never_appear(): void
    {
        $this->consult($this->visit(10), ['bp_sys' => 999 > 260 ? 120 : 120, 'bp_dia' => 80], 'draft');   // a draft
        $this->assertSame([], app(MeasurementHistory::class)->for($this->patient));

        $other = Patient::factory()->create();
        $v = Visit::factory()->create(['patient_id' => $other->id, 'doctor_id' => $this->dr->id]);
        $this->consult($v, ['pulse' => 90]);
        $this->assertSame([], app(MeasurementHistory::class)->for($this->patient));
        $this->assertSame(['pulse'], array_column(app(MeasurementHistory::class)->for($other), 'key'));
    }

    public function test_the_tab_shows_numbers_without_any_judgement_and_only_when_there_is_data(): void
    {
        $first = $this->visit(30);   // the doctor treats this patient, but nothing has been measured yet
        $this->actingAs($this->drUser)->get("/patients/{$this->patient->id}/records")->assertOk()->assertDontSee('rec-trends', false);
        $this->consult($first, ['bp_sys' => 150, 'bp_dia' => 95]);
        $this->consult($this->visit(0), ['bp_sys' => 132, 'bp_dia' => 84]);

        $page = $this->actingAs($this->drUser)->get("/patients/{$this->patient->id}/records?tab=trends")->assertOk();
        $page->assertSee('Trends')->assertSee('Blood pressure')->assertSee('132/84')->assertSee('150/95')->assertSee('the doctor reads and judges them');
        foreach (['abnormal', 'high', 'normal range', 'hypertensive'] as $judgement) {
            $this->assertStringNotContainsString($judgement, strtolower(strip_tags(explode('id="rec-trends"', $page->getContent())[1] ?? '')), "the trends tab says \"$judgement\"");
        }
    }

    public function test_only_people_who_may_read_records_see_trends_and_another_clinic_never_does(): void
    {
        $this->consult($this->visit(0), ['pulse' => 78]);
        $rita = User::factory()->create()->assignRole('receptionist');
        $this->actingAs($rita)->get("/patients/{$this->patient->id}/records")->assertForbidden();

        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new \App\Models\Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $this->actingAs($adminB)->get("/patients/{$this->patient->id}/records?tab=trends")->assertNotFound();
    }

    public function test_the_new_document_categories_are_accepted(): void
    {
        $this->assertSame(['clinical_photo', 'eye_report', 'audiometry', 'ultrasound', 'procedure_note'], array_values(array_intersect(array_keys(DocumentCategory::options()), ['clinical_photo', 'eye_report', 'audiometry', 'ultrasound', 'procedure_note'])));
        foreach (DocumentCategory::cases() as $c) {
            $this->assertNotSame('', $c->label());
            $this->assertNotSame('', $c->badge());
        }
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->visit(1);   // the doctor treats this patient
        $this->actingAs($this->drUser)->post("/patients/{$this->patient->id}/records/documents", ['file' => $file, 'category' => 'clinical_photo', 'title' => 'Rash, left arm'])->assertSessionHasNoErrors();
        $this->assertSame('clinical_photo', \App\Models\PatientDocument::firstOrFail()->category->value);
    }
}
