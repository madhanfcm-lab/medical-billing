<?php

namespace Tests\Feature;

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

/** Phase 0 speed tools on the consultation screen: quick picks, copy from the previous visit, quiet autosave. */
class ConsultationSpeedTest extends TestCase
{
    use RefreshDatabase;

    private User $drUser;

    private Patient $patient;

    private Visit $first;

    private Visit $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $org = Organization::query()->firstOrFail();
        DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
        DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => 'general_medicine', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $dr = Doctor::factory()->create(['user_id' => $this->drUser->id]);
        $this->patient = Patient::factory()->create();
        $this->first = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr->id, 'visit_date' => today()->subDays(20)]);
        $this->second = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr->id, 'visit_date' => today()]);
    }

    private function url(Visit $v): string
    {
        return "/visits/{$v->id}/consultations/general_medicine";
    }

    private function writeFirst(): void
    {
        $this->actingAs($this->drUser)->post($this->url($this->first), ['action' => 'final', 'data' => [
            'complaint' => 'Fever for 3 days', 'diagnosis' => 'Type 2 diabetes mellitus', 'history' => 'Known diabetic for 6 years', 'examination' => 'Pulse regular', 'plan' => 'Continue metformin',
            'pulse' => 88, 'bp_sys' => 130, 'bp_dia' => 84,
        ]])->assertSessionHasNoErrors();
    }

    public function test_the_complaint_field_offers_quick_picks(): void
    {
        $this->actingAs($this->drUser)->get($this->url($this->second))->assertOk()->assertSee('data-cons-quick="Fever"', false)->assertSee('Quick picks');
    }

    public function test_copy_from_previous_visit_offers_only_the_written_fields_of_the_same_specialty(): void
    {
        $this->actingAs($this->drUser)->get($this->url($this->second))->assertOk()->assertDontSee('Copy from the previous visit');   // nothing earlier yet
        $this->writeFirst();

        $page = $this->actingAs($this->drUser)->get($this->url($this->second))->assertOk()->assertSee('Copy from the previous visit');
        $json = html_entity_decode($page->getContent());
        preg_match("/data-cons-carry='(\{.*?\})'/s", $json, $m);
        $values = json_decode($m[1], true);
        $this->assertSame('Type 2 diabetes mellitus', $values['diagnosis']);
        $this->assertSame('Known diabetic for 6 years', $values['history']);
        $this->assertSame('Continue metformin', $values['plan']);
        foreach (['complaint', 'pulse', 'bp_sys', 'bp_dia', 'follow_up_date'] as $never) {
            $this->assertArrayNotHasKey($never, $values, "$never was offered for copying");
        }
    }

    public function test_the_copy_offer_never_comes_from_another_patient_or_clinic_or_another_specialty(): void
    {
        $this->writeFirst();
        $other = Patient::factory()->create();
        $dr = Doctor::where('user_id', $this->drUser->id)->firstOrFail();
        $v = Visit::factory()->create(['patient_id' => $other->id, 'doctor_id' => $dr->id]);
        $this->actingAs($this->drUser)->get($this->url($v))->assertOk()->assertDontSee('Copy from the previous visit');

        // a consultation of another specialty is not offered as a source
        VisitConsultation::query()->update(['specialty' => 'dermatology']);
        $this->actingAs($this->drUser)->get($this->url($this->second))->assertOk()->assertDontSee('Copy from the previous visit');
    }

    public function test_a_finalized_consultation_has_no_copy_button_and_no_chips(): void
    {
        $this->writeFirst();
        $this->actingAs($this->drUser)->get($this->url($this->first))->assertOk()->assertDontSee('Copy from the previous visit')->assertDontSee('data-cons-quick', false);
    }

    public function test_autosave_saves_a_draft_quietly_and_never_finalizes(): void
    {
        $r = $this->actingAs($this->drUser)->postJson($this->url($this->second), ['action' => 'draft', 'data' => ['complaint' => 'Cough', 'history' => 'Since Monday']]);
        $r->assertOk()->assertJson(['saved' => true])->assertJsonStructure(['saved', 'at']);
        $r->assertSessionMissing('success');
        $c = VisitConsultation::where('visit_id', $this->second->id)->firstOrFail();
        $this->assertFalse($c->isFinal());
        $this->assertSame('Since Monday', $c->data['history']);

        // saving again replaces the draft: one consultation per visit
        $this->actingAs($this->drUser)->postJson($this->url($this->second), ['action' => 'draft', 'data' => ['complaint' => 'Cough', 'history' => 'Since Monday, worse at night']])->assertOk();
        $this->assertSame(1, VisitConsultation::where('visit_id', $this->second->id)->count());
        $this->assertSame('Since Monday, worse at night', VisitConsultation::where('visit_id', $this->second->id)->firstOrFail()->data['history']);
    }

    public function test_autosave_with_a_bad_value_changes_nothing_and_answers_in_json(): void
    {
        $this->actingAs($this->drUser)->postJson($this->url($this->second), ['action' => 'draft', 'data' => ['complaint' => 'Cough', 'pulse' => 9999]])->assertStatus(422)->assertJsonValidationErrors('data.pulse');
        $this->assertSame(0, VisitConsultation::where('visit_id', $this->second->id)->count());
    }

    public function test_finalizing_still_validates_and_is_not_a_quiet_save(): void
    {
        $r = $this->actingAs($this->drUser)->postJson($this->url($this->second), ['action' => 'final', 'data' => ['complaint' => 'Cough']]);   // diagnosis missing
        $r->assertStatus(422);
        $this->assertSame(0, VisitConsultation::where('visit_id', $this->second->id)->count());
        $this->actingAs($this->drUser)->post($this->url($this->second), ['action' => 'final', 'data' => ['complaint' => 'Cough', 'diagnosis' => 'Viral cold']])->assertRedirect();
        $this->assertTrue(VisitConsultation::where('visit_id', $this->second->id)->firstOrFail()->isFinal());
    }

    public function test_only_people_who_may_manage_consultations_can_autosave(): void
    {
        $rita = User::factory()->create()->assignRole('receptionist');
        $this->actingAs($rita)->postJson($this->url($this->second), ['action' => 'draft', 'data' => ['complaint' => 'x']])->assertForbidden();
        $this->assertSame(0, VisitConsultation::count());
    }
}
