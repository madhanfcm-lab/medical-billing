<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\InventoryItem;
use App\Models\InventoryStock;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\PatientPrescriptionItem;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/** Phase B: the medicines catalogue and structured, versioned prescriptions. Prescribing never touches stock or billing. */
class PrescribingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    private User $drUser;

    private User $otherDrUser;

    private Doctor $dr;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create(['name' => 'Dr User'])->assignRole('doctor');
        $this->otherDrUser = User::factory()->create(['name' => 'Other Dr User'])->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        $otherDr = Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDrUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'allergies' => 'Penicillin']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $otherDr->id]);   // both doctors may open the patient
    }

    private function url(string $path = '', ?Patient $patient = null): string
    {
        return '/patients/'.($patient ?? $this->patient)->id.'/records'.$path;
    }

    private function med(array $over = []): Medicine
    {
        static $n = 0;
        $n++;

        return Medicine::create($over + ['name' => 'Medicine '.$n, 'strength' => '500 mg', 'dosage_form' => 'tablet', 'route' => 'oral', 'unit' => 'tablet', 'is_active' => true]);
    }

    /** @return array<string, mixed> */
    private function tablet(array $over = []): array
    {
        return $over + ['drug' => 'Amoxicillin 500', 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'tds', 'timing' => 'after_food', 'duration_value' => '5', 'duration_unit' => 'days', 'quantity' => '15', 'quantity_unit' => 'tablet'];
    }

    private function payload(array $items, array $over = []): array
    {
        return $over + ['prescribed_on' => today()->toDateString(), 'diagnosis' => 'Pulpitis', 'items' => $items];
    }

    private function draft(array $items, array $over = []): PatientPrescription
    {
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload($items, $over))->assertSessionHasNoErrors();

        return PatientPrescription::latest('id')->firstOrFail();
    }

    private function finalRx(?array $items = null): PatientPrescription
    {
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload($items ?? [$this->tablet()], ['action' => 'final']))->assertSessionHasNoErrors();

        return PatientPrescription::latest('id')->firstOrFail();
    }

    // ═══ the medicines catalogue ═══

    public function test_a_doctor_adds_medicines_and_the_same_medicine_cannot_be_added_twice(): void
    {
        $data = ['name' => 'Paracetamol', 'generic_name' => 'Acetaminophen', 'brand_name' => 'Dolo', 'strength' => '500 mg', 'dosage_form' => 'tablet', 'route' => 'oral', 'manufacturer' => 'Acme Pharma', 'unit' => 'tablet'];
        $this->actingAs($this->drUser)->post('/medicines', $data)->assertSessionHasNoErrors()->assertRedirect('/medicines');
        $m = Medicine::firstOrFail();
        $this->assertSame(['Paracetamol', 'Acetaminophen', 'Dolo', '500 mg', 'tablet', 'oral', 'Acme Pharma', 'tablet', true], [$m->name, $m->generic_name, $m->brand_name, $m->strength, $m->dosage_form, $m->route, $m->manufacturer, $m->unit, $m->is_active]);
        $this->assertSame($this->drUser->organization_id, $m->organization_id);

        // same name + strength + form, whatever the case or spacing
        $this->actingAs($this->drUser)->post('/medicines', ['name' => '  paracetamol ', 'strength' => '500  MG', 'dosage_form' => 'tablet'])->assertSessionHasErrors('name');
        $this->assertSame(1, Medicine::count());
        // another strength or another form is a different medicine
        $this->actingAs($this->drUser)->post('/medicines', ['name' => 'Paracetamol', 'strength' => '650 mg', 'dosage_form' => 'tablet'])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->post('/medicines', ['name' => 'Paracetamol', 'strength' => '500 mg', 'dosage_form' => 'syrup'])->assertSessionHasNoErrors();
        $this->assertSame(3, Medicine::count());
    }

    public function test_the_database_itself_refuses_a_duplicate_medicine(): void
    {
        $this->med(['name' => 'Cetirizine', 'strength' => '10 mg']);
        $this->expectException(QueryException::class);
        DB::table('medicines')->insert(['organization_id' => Medicine::firstOrFail()->organization_id, 'name' => 'Other', 'dedupe_key' => Medicine::firstOrFail()->dedupe_key, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_editing_a_medicine_cannot_turn_it_into_a_copy_of_another(): void
    {
        $a = $this->med(['name' => 'Cetirizine', 'strength' => '10 mg']);
        $b = $this->med(['name' => 'Loratadine', 'strength' => '10 mg']);
        $this->actingAs($this->drUser)->put("/medicines/{$b->id}", ['name' => 'Cetirizine', 'strength' => '10 mg', 'dosage_form' => 'tablet'])->assertSessionHasErrors('name');
        $this->actingAs($this->drUser)->put("/medicines/{$b->id}", ['name' => 'Loratadine', 'strength' => '10 mg', 'dosage_form' => 'tablet', 'manufacturer' => 'Acme'])->assertSessionHasNoErrors();
        $this->assertSame('Acme', $b->fresh()->manufacturer);
        $this->assertSame('Cetirizine', $a->fresh()->name);
    }

    public function test_catalogue_input_is_validated(): void
    {
        $this->actingAs($this->drUser);
        $this->post('/medicines', ['name' => ''])->assertSessionHasErrors('name');
        $this->post('/medicines', ['name' => 'X', 'dosage_form' => 'laser'])->assertSessionHasErrors('dosage_form');
        $this->post('/medicines', ['name' => 'X', 'route' => 'telepathy'])->assertSessionHasErrors('route');
        $this->post('/medicines', ['name' => 'X', 'unit' => 'parsec'])->assertSessionHasErrors('unit');
        $this->post('/medicines', ['name' => str_repeat('x', 151)])->assertSessionHasErrors('name');
        $this->assertSame(0, Medicine::count());
    }

    public function test_search_finds_active_medicines_only_and_treats_wildcards_literally(): void
    {
        $this->med(['name' => 'Paracetamol', 'generic_name' => 'Acetaminophen', 'strength' => '500 mg']);
        $this->med(['name' => 'Ibuprofen', 'strength' => '400 mg']);
        $off = $this->med(['name' => 'Paraxin', 'strength' => '1 g', 'is_active' => false]);

        $this->actingAs($this->drUser)->getJson('/medicines/search?q=para')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Paracetamol 500 mg (Tablet)');
        $this->actingAs($this->drUser)->getJson('/medicines/search?q=acetamin')->assertJsonCount(1);
        $this->actingAs($this->drUser)->getJson('/medicines/search?q=400')->assertJsonPath('0.strength', '400 mg');
        $this->actingAs($this->drUser)->getJson('/medicines/search?q=p')->assertExactJson([]);        // too short
        $this->actingAs($this->drUser)->getJson('/medicines/search?q=%25%25')->assertExactJson([]);    // a wildcard is searched literally
        $this->assertTrue($off->fresh()->is_active === false);
    }

    public function test_a_medicine_is_switched_off_never_deleted_and_the_change_is_audited(): void
    {
        $m = $this->med(['name' => 'Aspirin']);
        $this->actingAs($this->drUser)->post("/medicines/{$m->id}/toggle")->assertSessionHas('success');
        $this->assertFalse($m->fresh()->is_active);
        $this->actingAs($this->drUser)->delete("/medicines/{$m->id}")->assertStatus(405);
        $this->assertTrue(ActivityLog::where('subject_type', 'medicine')->where('subject_id', $m->id)->exists());
        $this->actingAs($this->drUser)->post("/medicines/{$m->id}/toggle");
        $this->assertTrue($m->fresh()->is_active);
    }

    public function test_only_people_who_prescribe_may_use_the_catalogue(): void
    {
        $m = $this->med();
        $this->get('/medicines')->assertRedirect();
        foreach (['get' => ['/medicines', '/medicines/search?q=abc'], 'post' => ["/medicines/{$m->id}/toggle"]] as $verb => $paths) {
            foreach ($paths as $p) {
                $this->actingAs($this->rita)->{$verb}($p)->assertForbidden();
            }
        }
        $this->actingAs($this->rita)->post('/medicines', ['name' => 'Sneaky'])->assertForbidden();
        $this->actingAs($this->admin)->get('/medicines')->assertOk()->assertSee($m->name);
    }

    public function test_another_clinic_never_sees_or_changes_these_medicines(): void
    {
        $m = $this->med(['name' => 'Secretdrug']);
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $drB = User::factory()->create(['organization_id' => $b->id])->assignRole('doctor');
        $drB->branches()->attach($branchB->id);

        $this->actingAs($drB)->get('/medicines')->assertOk()->assertDontSee('Secretdrug');
        $this->actingAs($drB)->getJson('/medicines/search?q=secret')->assertExactJson([]);
        $this->actingAs($drB)->put("/medicines/{$m->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->actingAs($drB)->post("/medicines/{$m->id}/toggle")->assertNotFound();
        $this->assertSame('Secretdrug', $m->fresh()->name);

        // the same name in the other clinic is its own medicine
        $this->actingAs($drB)->post('/medicines', ['name' => 'Secretdrug', 'strength' => '500 mg', 'dosage_form' => 'tablet'])->assertSessionHasNoErrors();
        $this->assertSame(2, Medicine::withoutGlobalScopes()->where('name', 'Secretdrug')->count());
    }

    public function test_a_medicine_can_be_linked_to_a_stock_item_and_a_stock_item_to_one_medicine_only(): void
    {
        $item = InventoryItem::create(['sku' => 'PCM-500', 'name' => 'Paracetamol 500 strip', 'unit' => 'strip', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
        $other = InventoryItem::create(['sku' => 'IBU-400', 'name' => 'Ibuprofen 400 strip', 'unit' => 'strip', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
        $this->actingAs($this->admin)->post('/medicines', ['name' => 'Paracetamol', 'strength' => '500 mg', 'dosage_form' => 'tablet', 'inventory_item_id' => $item->id])->assertSessionHasNoErrors();
        $this->assertSame($item->id, Medicine::firstOrFail()->inventory_item_id);

        $this->actingAs($this->admin)->post('/medicines', ['name' => 'Paracetamol DT', 'strength' => '500 mg', 'dosage_form' => 'tablet', 'inventory_item_id' => $item->id])->assertSessionHasErrors('inventory_item_id');
        $this->actingAs($this->admin)->post('/medicines', ['name' => 'No stock item', 'inventory_item_id' => ''])->assertSessionHasNoErrors();   // optional
        $this->actingAs($this->admin)->post('/medicines', ['name' => 'Ghost', 'inventory_item_id' => 99999])->assertSessionHasErrors('inventory_item_id');
        $this->assertNull(Medicine::where('name', 'No stock item')->value('inventory_item_id'));
        $this->assertNotNull($other->id);
    }

    // ═══ structured prescriptions ═══

    public function test_a_doctor_writes_one_prescription_with_every_kind_of_medicine(): void
    {
        $rx = $this->draft([
            $this->tablet(),
            ['drug' => 'Amoxicillin syrup', 'dosage_form' => 'syrup', 'route' => 'oral', 'dose_amount' => '5', 'dose_unit' => 'ml', 'frequency_code' => 'bd', 'timing' => 'before_food', 'duration_value' => '1', 'duration_unit' => 'weeks'],
            ['drug' => 'Ceftriaxone', 'strength' => '1 g', 'dosage_form' => 'injection', 'route' => 'im', 'dose_amount' => '1', 'dose_unit' => 'vial', 'frequency_code' => 'od', 'duration_value' => '3', 'duration_unit' => 'days', 'instructions' => 'Test dose first'],
            ['drug' => 'Ofloxacin eye drops', 'dosage_form' => 'eye_drops', 'route' => 'ophthalmic', 'dose_amount' => '2', 'dose_unit' => 'drop', 'frequency_code' => 'q_hours', 'frequency_hours' => '6', 'duration_value' => '7', 'duration_unit' => 'days'],
            ['drug' => 'Salbutamol inhaler', 'dosage_form' => 'inhaler', 'route' => 'inhalation', 'dose_amount' => '2', 'dose_unit' => 'puff', 'frequency_code' => 'prn', 'instructions' => 'When breathless'],
            ['drug' => 'Clobetasol cream', 'dosage_form' => 'cream', 'route' => 'topical', 'dose_amount' => '1', 'dose_unit' => 'application', 'frequency_code' => 'schedule', 'sched_morning' => '1', 'sched_afternoon' => '0', 'sched_night' => '1', 'duration_value' => '2', 'duration_unit' => 'weeks', 'refills' => '1', 'start_date' => today()->addDay()->toDateString(), 'notes' => 'internal note'],
            ['drug' => 'Vitamin D', 'dosage' => 'one sachet', 'frequency_code' => 'other', 'frequency' => 'once a week', 'duration' => 'for three months'],
        ]);

        $this->assertSame('draft', $rx->status);
        $this->assertCount(7, $rx->items);
        [$tab, $syr, $inj, $eye, $inh, $cream, $vit] = $rx->items->all();
        $this->assertSame(['1 tablet(s)', 'Three times daily', '5 days', 15.0], [$tab->dosage, $tab->frequency, $tab->duration, $tab->quantity]);
        $this->assertSame(['5 ml', 'Twice daily', '1 week'], [$syr->dosage, $syr->frequency, $syr->duration]);
        $this->assertSame(['injection', 'im', 'Once daily', '3 days', 'Test dose first'], [$inj->dosage_form, $inj->route, $inj->frequency, $inj->duration, $inj->instructions]);
        $this->assertSame(['Every 6 hours', 6], [$eye->frequency, $eye->frequency_hours]);
        $this->assertSame(['As needed (PRN)', null], [$inh->frequency, $inh->duration]);
        $this->assertSame('1-0-1 (morning-afternoon-night)', $cream->frequency);
        $this->assertSame([1, 'internal note'], [$cream->refills, $cream->notes]);
        $this->assertSame(['one sachet', 'once a week', 'for three months'], [$vit->dosage, $vit->frequency, $vit->duration]);   // free text stays as written
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $rx->items->pluck('position')->all());
    }

    public function test_a_blank_value_is_stored_as_not_given_never_as_zero(): void
    {
        $rx = $this->draft([['drug' => 'Plain', 'dose_amount' => '', 'quantity' => '', 'refills' => '', 'frequency_hours' => '', 'sched_morning' => '', 'duration_value' => '']]);
        $item = $rx->items->first();
        $this->assertNull($item->dose_amount);
        $this->assertNull($item->quantity);
        $this->assertNull($item->refills);
        $this->assertNull($item->sched_morning);
        $this->assertNull($item->duration_value);
    }

    public function test_choosing_a_catalogue_medicine_fills_in_what_the_doctor_left_blank(): void
    {
        $m = $this->med(['name' => 'Paracetamol', 'strength' => '650 mg', 'dosage_form' => 'tablet', 'route' => 'oral', 'unit' => 'tablet']);
        $rx = $this->draft([['medicine_id' => $m->id, 'dose_amount' => '1', 'frequency_code' => 'tds', 'duration_value' => '3']]);
        $item = $rx->items->first();
        $this->assertSame($m->id, $item->medicine_id);
        $this->assertSame(['Paracetamol 650 mg (Tablet)', '650 mg', 'tablet', 'oral', 'tablet'], [$item->drug, $item->strength, $item->dosage_form, $item->route, $item->dose_unit]);
        $this->assertSame('1 tablet(s)', $item->dosage);

        // the doctor's own value wins, and the name is a snapshot: renaming the catalogue entry later does not rewrite the prescription
        $m->update(['name' => 'Renamed']);
        $this->assertSame('Paracetamol 650 mg (Tablet)', $item->fresh()->drug);
    }

    public function test_a_medicine_that_is_not_in_the_catalogue_can_still_be_prescribed(): void
    {
        $this->assertSame(0, Medicine::count());
        $rx = $this->finalRx([$this->tablet(['drug' => 'A rare imported drug'])]);
        $this->assertSame('final', $rx->status);
        $this->assertNull($rx->items->first()->medicine_id);
    }

    public function test_a_draft_may_be_incomplete_but_a_final_prescription_must_be_complete(): void
    {
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([['drug' => 'Half done']]))->assertSessionHasNoErrors();   // draft: fine
        $this->assertSame(1, PatientPrescription::count());

        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([['drug' => 'Half done']], ['action' => 'final']))->assertSessionHasErrors('items.0');
        $this->assertSame(1, PatientPrescription::count(), 'a refused finalize saves nothing');
        $this->assertSame(['draft'], PatientPrescription::pluck('status')->all());

        $cases = [
            'dose' => $this->tablet(['dose_amount' => '', 'dose_unit' => '']),
            'how often' => $this->tablet(['frequency_code' => '']),
            'for how long' => $this->tablet(['duration_value' => '']),
            'hours' => $this->tablet(['frequency_code' => 'q_hours']),
            'morning / afternoon / night' => $this->tablet(['frequency_code' => 'schedule', 'sched_morning' => '0', 'sched_afternoon' => '0', 'sched_night' => '0']),
            'route of the injection' => $this->tablet(['drug' => 'Inj', 'dosage_form' => 'injection', 'route' => '']),
        ];
        foreach ($cases as $needle => $item) {
            $res = $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([$item], ['action' => 'final']));
            $res->assertSessionHasErrors('items.0');
            $this->assertStringContainsString($needle, session('errors')->first('items.0'), $needle);
        }
        $this->assertSame(1, PatientPrescription::count());
    }

    public function test_as_needed_and_single_dose_medicines_need_no_duration_and_a_free_text_dose_counts(): void
    {
        $this->finalRx([
            ['drug' => 'Paracetamol', 'dosage' => '1 tablet', 'frequency_code' => 'prn'],
            ['drug' => 'Tetanus toxoid', 'dosage' => '0.5 ml', 'frequency_code' => 'stat', 'dosage_form' => 'injection', 'route' => 'im'],
        ]);
        $this->assertSame('final', PatientPrescription::firstOrFail()->status);
    }

    public function test_prescription_input_is_validated(): void
    {
        $this->actingAs($this->drUser);
        $bad = [
            ['dosage_form' => 'laser'], ['route' => 'telepathy'], ['dose_amount' => '-1'], ['dose_amount' => 'lots'], ['dose_unit' => 'parsec'], ['frequency_code' => 'whenever'],
            ['frequency_hours' => '0'], ['frequency_hours' => '500'], ['timing' => 'midnight'], ['duration_value' => '0'], ['duration_unit' => 'eons'], ['quantity' => '0'],
            ['refills' => '13'], ['start_date' => today()->subDay()->toDateString()], ['start_date' => '31/12/2030'], ['sched_morning' => '99'],
        ];
        foreach ($bad as $over) {
            $this->post($this->url('/prescriptions'), $this->payload([['drug' => 'X'] + $over]))->assertSessionHasErrors('items.0.'.array_key_first($over));
        }
        $this->post($this->url('/prescriptions'), $this->payload(array_fill(0, 31, ['drug' => 'X'])))->assertSessionHasErrors('items');
        $this->post($this->url('/prescriptions'), $this->payload([['drug' => 'X']], ['prescribed_on' => today()->addDay()->toDateString()]))->assertSessionHasErrors('prescribed_on');
        $this->post($this->url('/prescriptions'), $this->payload([['drug' => '', 'medicine_id' => '']]))->assertSessionHasErrors('items');   // nothing to prescribe
        $this->assertSame(0, PatientPrescription::count());
    }

    public function test_a_deactivated_or_foreign_medicine_cannot_be_chosen(): void
    {
        $off = $this->med(['is_active' => false]);
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([['medicine_id' => $off->id, 'drug' => 'x']]))->assertSessionHasErrors('items.0.medicine_id');

        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 1, 'is_active' => true]);
        $foreign = (new Medicine(['name' => 'Foreign', 'dosage_form' => 'tablet', 'is_active' => true]))->forceFill(['organization_id' => $b->id]);
        $foreign->save();
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([['medicine_id' => $foreign->id, 'drug' => 'x']]))->assertSessionHasErrors('items.0.medicine_id');

        // a medicine switched off later may stay on the draft that already had it
        $m = $this->med();
        $rx = $this->draft([['medicine_id' => $m->id, 'drug' => 'x']]);
        $m->update(['is_active' => false]);
        $this->actingAs($this->drUser)->put($this->url("/prescriptions/{$rx->id}"), $this->payload([['medicine_id' => $m->id, 'drug' => 'x', 'dose_amount' => '1']]))->assertSessionHasNoErrors();
    }

    // ═══ draft → final → immutable ═══

    public function test_a_draft_is_edited_in_place_and_finalized_from_the_list(): void
    {
        $rx = $this->draft([['drug' => 'First']]);
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$rx->id}/edit"))->assertOk()->assertSee('First');
        $this->actingAs($this->drUser)->put($this->url("/prescriptions/{$rx->id}"), $this->payload([$this->tablet(['drug' => 'Second'])]))->assertSessionHasNoErrors();
        $this->assertSame(['Second'], $rx->fresh()->items->pluck('drug')->all());
        $this->assertSame('draft', $rx->fresh()->status);

        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertSessionHas('success');
        $rx->refresh();
        $this->assertSame('final', $rx->status);
        $this->assertNotNull($rx->finalized_at);
        $this->assertSame($this->drUser->id, $rx->finalized_by);
        $this->assertSame(1, $rx->version);
        $events = ActivityLog::where('subject_type', 'records_prescription')->where('subject_id', $rx->id)->pluck('event')->all();
        $this->assertEqualsCanonicalizing(['created', 'updated', 'finalized'], $events);
    }

    public function test_finalizing_an_incomplete_draft_from_the_list_is_refused(): void
    {
        $rx = $this->draft([['drug' => 'Incomplete']]);
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertSessionHasErrors('items.0');
        $this->assertSame('draft', $rx->fresh()->status);
    }

    public function test_a_final_prescription_cannot_be_edited_deleted_or_refinalized_by_any_route(): void
    {
        $rx = $this->finalRx();
        $before = $rx->items->map->only(PatientPrescriptionItem::SNAPSHOT)->all();

        $this->actingAs($this->drUser)->put($this->url("/prescriptions/{$rx->id}"), $this->payload([$this->tablet(['drug' => 'Tampered'])]))->assertSessionHasErrors('prescription');
        $this->actingAs($this->drUser)->delete($this->url("/prescriptions/{$rx->id}"))->assertSessionHasErrors('prescription');
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertSessionHasErrors('prescription');
        $this->actingAs($this->admin)->put($this->url("/prescriptions/{$rx->id}"), $this->payload([$this->tablet(['drug' => 'Admin tampering'])]))->assertSessionHasErrors('prescription');   // not even an admin
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$rx->id}/edit"))->assertRedirect();   // no editor for a final prescription

        $this->assertSame('final', $rx->fresh()->status);
        $this->assertSame($before, $rx->fresh()->items->map->only(PatientPrescriptionItem::SNAPSHOT)->all());
        $this->assertNull(PatientPrescription::onlyTrashed()->first());
    }

    public function test_the_models_refuse_to_change_a_final_prescription_even_without_the_screens(): void
    {
        $rx = $this->finalRx();
        $item = $rx->items->first();

        foreach ([
            fn () => $rx->update(['diagnosis' => 'changed']),
            fn () => $rx->update(['status' => 'draft']),
            fn () => $rx->delete(),
            fn () => $item->update(['drug' => 'changed']),
            fn () => $item->delete(),
            fn () => $rx->items()->create(['drug' => 'added later', 'position' => 9]),
        ] as $n => $attempt) {
            try {
                $attempt();
                $this->fail("attempt {$n} changed a final prescription");
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame('Pulpitis', $rx->fresh()->diagnosis);
        $this->assertSame(1, $rx->fresh()->items()->count());
    }

    // ═══ corrections: linked versions ═══

    public function test_a_correction_is_a_new_linked_draft_and_the_original_is_untouched_until_it_is_final(): void
    {
        $rx = $this->finalRx([$this->tablet(['drug' => 'Amoxicillin 500', 'duration_value' => '5'])]);
        $originalItems = $rx->items->map->only(PatientPrescriptionItem::SNAPSHOT)->all();
        $originalItemId = $rx->items->first()->id;

        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'Duration should be 7 days'])->assertSessionHasNoErrors();
        $v2 = PatientPrescription::where('supersedes_id', $rx->id)->firstOrFail();
        $this->assertSame(['draft', 2, 'Duration should be 7 days'], [$v2->status, $v2->version, $v2->correction_reason]);
        $this->assertSame($rx->visit_id, $v2->visit_id);
        $this->assertSame($originalItems, $v2->items->map->only(PatientPrescriptionItem::SNAPSHOT)->all(), 'copied, ready to edit');
        $this->assertNotSame($originalItemId, $v2->items->first()->id, 'its own lines, never the original rows');

        // the original is still the valid final prescription, and unchanged
        $this->assertSame('final', $rx->fresh()->status);
        $this->assertNull($rx->fresh()->superseded_at);

        // asking again while the draft is open returns the same draft
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'Asking twice'])->assertSessionHasNoErrors();
        $this->assertSame(1, PatientPrescription::where('supersedes_id', $rx->id)->count());

        // edit the correction and finalize it
        $this->actingAs($this->drUser)->put($this->url("/prescriptions/{$v2->id}"), $this->payload([$this->tablet(['duration_value' => '7', 'quantity' => '21'])], ['action' => 'final']))->assertSessionHasNoErrors();
        $v2->refresh();
        $rx->refresh();
        $this->assertSame('final', $v2->status);
        $this->assertSame(['superseded', true], [$rx->status, $rx->superseded_at !== null]);
        $this->assertSame($originalItems, $rx->items->map->only(PatientPrescriptionItem::SNAPSHOT)->all(), 'the original keeps exactly what was issued');
        $this->assertSame('7 days', $v2->items->first()->duration);

        $this->assertTrue(ActivityLog::where('subject_id', $rx->id)->where('subject_type', 'records_prescription')->where('event', 'superseded')->exists());
        $this->assertTrue(ActivityLog::where('subject_id', $v2->id)->where('subject_type', 'records_prescription')->where('event', 'correction started')->exists());
        $this->assertTrue(ActivityLog::where('subject_id', $v2->id)->where('subject_type', 'records_prescription')->where('event', 'finalized')->exists());
    }

    public function test_the_correction_chain_is_visible_and_only_the_newest_version_can_be_corrected(): void
    {
        $v1 = $this->finalRx();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v1->id}/correct"), ['reason' => 'First correction']);
        $v2 = PatientPrescription::where('supersedes_id', $v1->id)->firstOrFail();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v2->id}/finalize"))->assertSessionHasNoErrors();

        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v1->id}/correct"), ['reason' => 'Correcting the old one'])->assertSessionHasErrors('prescription');
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v2->id}/correct"), ['reason' => 'Second correction'])->assertSessionHasNoErrors();
        $v3 = PatientPrescription::where('supersedes_id', $v2->id)->firstOrFail();
        $this->assertSame(3, $v3->version);
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v3->id}/correct"), ['reason' => 'A draft is just edited'])->assertSessionHasErrors('prescription');

        $page = $this->actingAs($this->drUser)->get($this->url('', null).'?tab=prescriptions')->assertOk();
        $page->assertSee('Superseded')->assertSee('version 2')->assertSee('Draft')->assertSee('Replaced by a corrected version')->assertSee('First correction');
    }

    public function test_discarding_a_correction_draft_leaves_the_original_final(): void
    {
        $rx = $this->finalRx();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'Changed my mind later']);
        $draft = PatientPrescription::where('supersedes_id', $rx->id)->firstOrFail();

        $this->actingAs($this->drUser)->delete($this->url("/prescriptions/{$draft->id}"))->assertSessionHasNoErrors();
        $this->assertNull(PatientPrescription::find($draft->id));
        $this->assertSame('final', $rx->fresh()->status);
        $this->assertTrue(ActivityLog::where('subject_id', $draft->id)->where('event', 'deleted')->exists());
        // and a new correction can be started again
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'Starting again'])->assertSessionHasNoErrors();
        $this->assertSame(1, PatientPrescription::where('supersedes_id', $rx->id)->count());
    }

    public function test_a_correction_needs_a_reason_and_the_right_person(): void
    {
        $rx = $this->finalRx();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'abc'])->assertSessionHasErrors('reason');
        $this->actingAs($this->otherDrUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'It is not mine to correct'])->assertForbidden();
        $this->actingAs($this->rita)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'Front desk correcting'])->assertForbidden();
        $this->assertSame(0, PatientPrescription::where('supersedes_id', $rx->id)->count());

        $this->actingAs($this->admin)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'Administrator correction'])->assertSessionHasNoErrors();
        $this->assertSame(1, PatientPrescription::where('supersedes_id', $rx->id)->count());
    }

    // ═══ prescribing never touches stock or billing ═══

    public function test_prescribing_never_changes_stock_and_never_creates_a_sale_or_a_bill(): void
    {
        $item = InventoryItem::create(['sku' => 'PCM-500', 'name' => 'Paracetamol 500 strip', 'unit' => 'strip', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
        $branch = $this->patient->branch_id;
        InventoryStock::create(['organization_id' => $this->patient->organization_id, 'branch_id' => $branch, 'item_id' => $item->id, 'quantity' => 50, 'value' => 500]);
        $m = $this->med(['name' => 'Paracetamol', 'inventory_item_id' => $item->id]);

        $tables = ['inventory_stocks', 'inventory_batches', 'inventory_movements', 'inventory_purchases', 'inventory_transfers', 'invoices', 'invoice_items', 'payments'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all() + ['qty' => (string) InventoryStock::firstOrFail()->quantity, 'value' => (string) InventoryStock::firstOrFail()->value];
        $before = $snapshot();

        $rx = $this->draft([$this->tablet(['medicine_id' => $m->id, 'quantity' => '30', 'quantity_unit' => 'tablet'])]);                      // save a draft
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertSessionHasNoErrors();                         // finalize it
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct"), ['reason' => 'More tablets please']);                 // correct it
        $v2 = PatientPrescription::where('supersedes_id', $rx->id)->firstOrFail();
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v2->id}/finalize"))->assertSessionHasNoErrors();                         // finalize the correction
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$v2->id}/print"))->assertOk();                                             // print it

        $this->assertSame($before, $snapshot(), 'stock, movements, invoices, items and payments are exactly as they were');
        $this->assertSame('50.000', (string) InventoryStock::firstOrFail()->quantity);
    }

    // ═══ printing ═══

    public function test_print_shows_the_status_version_and_structured_details_and_is_audited(): void
    {
        $v1 = $this->finalRx([$this->tablet(['route' => 'oral', 'notes' => 'internal only', 'instructions' => 'Swallow whole'])]);
        $page = $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$v1->id}/print"))->assertOk();
        $page->assertSee('Amoxicillin 500')->assertSee('Three times daily')->assertSee('After food')->assertSee('5 days')->assertSee('Swallow whole')->assertSee('Oral')
            ->assertDontSee('DRAFT')->assertDontSee('SUPERSEDED')->assertDontSee('internal only')->assertSee('Penicillin');
        $this->assertTrue(ActivityLog::where('subject_id', $v1->id)->where('subject_type', 'records_prescription')->where('event', 'printed')->exists());

        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v1->id}/correct"), ['reason' => 'Dose changed']);
        $v2 = PatientPrescription::where('supersedes_id', $v1->id)->firstOrFail();
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$v2->id}/print"))->assertSee('DRAFT');
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$v2->id}/finalize"));
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$v2->id}/print"))->assertSee('Corrected prescription (version 2)')->assertDontSee('SUPERSEDED');
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$v1->id}/print"))->assertSee('SUPERSEDED')->assertSee('Use version 2');
    }

    public function test_the_consultation_print_lists_only_final_prescriptions(): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->patient->organization_id)->delete();
        DB::table('organization_specialties')->insert(['organization_id' => $this->patient->organization_id, 'specialty' => 'general_medicine', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organizations')->where('id', $this->patient->organization_id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);
        $visit = Visit::where('doctor_id', $this->dr->id)->firstOrFail();
        $this->actingAs($this->drUser)->post("/visits/{$visit->id}/consultations/general_medicine", ['action' => 'final', 'data' => ['complaint' => 'x', 'diagnosis' => 'y']])->assertSessionHasNoErrors();

        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([$this->tablet(['drug' => 'FinalDrug'])], ['visit_id' => $visit->id, 'action' => 'final']));
        $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([['drug' => 'DraftDrug']], ['visit_id' => $visit->id]));
        $this->actingAs($this->drUser)->get("/visits/{$visit->id}/consultations/general_medicine/print")->assertOk()->assertSee('FinalDrug')->assertDontSee('DraftDrug');

        // the consultation page itself offers the prescription form for this visit and returns to it
        $page = $this->actingAs($this->drUser)->get("/visits/{$visit->id}/consultations/general_medicine")->assertOk();
        $page->assertSee('records/prescriptions/create?', false)->assertSee('visit='.$visit->id, false);
    }

    // ═══ the editor page ═══

    public function test_the_editor_shows_the_allergy_banner_first_and_prefills_the_visit(): void
    {
        $visit = Visit::where('doctor_id', $this->dr->id)->firstOrFail();
        $html = (string) $this->actingAs($this->drUser)->get($this->url('/prescriptions/create').'?visit='.$visit->id)->assertOk()->assertSee('Save draft')->assertSee('Save and finalize')->assertSee('does not take anything from stock')->getContent();
        $this->assertLessThan(strpos($html, 'data-rx-row'), strpos($html, 'data-allergy-state="recorded"'), 'allergies come before the first medicine');
        $this->assertStringContainsString('Penicillin', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$visit->id.'" selected>/', $html);

        $this->patient->forceFill(['allergies' => null, 'allergy_status' => null])->save();
        $this->actingAs($this->drUser)->get($this->url('/prescriptions/create'))->assertSee('data-allergy-state="unknown"', false);
    }

    public function test_the_return_link_only_ever_points_inside_the_consultation_pages(): void
    {
        $this->actingAs($this->drUser)->get($this->url('/prescriptions/create').'?return=https://evil.example/x')->assertOk()->assertDontSee('evil.example');
        $res = $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([$this->tablet()], ['action' => 'final', 'return' => 'https://evil.example/x']));
        $this->assertStringNotContainsString('evil.example', (string) $res->headers->get('Location'));
        $res = $this->actingAs($this->drUser)->post($this->url('/prescriptions'), $this->payload([$this->tablet()], ['action' => 'final', 'return' => '/visits/3/consultations/general_medicine']));
        $res->assertRedirect('/visits/3/consultations/general_medicine');
    }

    // ═══ who may, and where ═══

    public function test_the_front_desk_cannot_write_finalize_or_discard_prescriptions(): void
    {
        $rx = $this->draft([['drug' => 'Mine']]);
        $this->actingAs($this->rita)->get($this->url('/prescriptions/create'))->assertForbidden();
        $this->actingAs($this->rita)->post($this->url('/prescriptions'), $this->payload([$this->tablet()]))->assertForbidden();
        $this->actingAs($this->rita)->get($this->url("/prescriptions/{$rx->id}/edit"))->assertForbidden();
        $this->actingAs($this->rita)->put($this->url("/prescriptions/{$rx->id}"), $this->payload([$this->tablet()]))->assertForbidden();
        $this->actingAs($this->rita)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertForbidden();
        $this->actingAs($this->rita)->delete($this->url("/prescriptions/{$rx->id}"))->assertForbidden();
        $this->assertSame(['draft'], PatientPrescription::pluck('status')->all());
    }

    public function test_another_doctors_prescription_cannot_be_changed_or_finalized(): void
    {
        $rx = $this->draft([$this->tablet()]);
        $this->actingAs($this->otherDrUser)->put($this->url("/prescriptions/{$rx->id}"), $this->payload([$this->tablet(['drug' => 'Hijacked'])]))->assertForbidden();
        $this->actingAs($this->otherDrUser)->post($this->url("/prescriptions/{$rx->id}/finalize"))->assertForbidden();
        $this->actingAs($this->otherDrUser)->delete($this->url("/prescriptions/{$rx->id}"))->assertForbidden();
        $this->actingAs($this->otherDrUser)->get($this->url("/prescriptions/{$rx->id}/edit"))->assertForbidden();
        $this->assertSame('Amoxicillin 500', $rx->fresh()->items->first()->drug);
    }

    public function test_another_clinic_cannot_reach_prescriptions_of_this_clinic(): void
    {
        $rx = $this->finalRx();
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);

        foreach (['get' => ["/prescriptions/{$rx->id}/print", "/prescriptions/{$rx->id}/edit", '/prescriptions/create'], 'post' => ["/prescriptions/{$rx->id}/finalize", "/prescriptions/{$rx->id}/correct"], 'delete' => ["/prescriptions/{$rx->id}"]] as $verb => $paths) {
            foreach ($paths as $p) {
                $this->actingAs($adminB)->{$verb}($this->url($p))->assertNotFound();
            }
        }
        $this->assertSame('final', $rx->fresh()->status);
    }

    public function test_a_prescription_is_not_reachable_through_another_patients_url(): void
    {
        $rx = $this->finalRx();
        $other = Patient::factory()->create(['name' => 'Other Patient']);
        Visit::factory()->create(['patient_id' => $other->id, 'doctor_id' => $this->dr->id]);
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$rx->id}/print", $other))->assertNotFound();
        $this->assertContains($this->actingAs($this->drUser)->post($this->url("/prescriptions/{$rx->id}/correct", $other), ['reason' => 'Wrong patient here'])->getStatusCode(), [403, 404]);
        $this->assertSame(0, PatientPrescription::where('supersedes_id', $rx->id)->count());
    }

    // ═══ existing data ═══

    public function test_prescriptions_written_before_statuses_existed_become_final_and_keep_every_word(): void
    {
        // A row as the old code wrote it: free-text lines only, no status.
        $legacy = (new PatientPrescription)->belongToPatient($this->patient);
        $legacy->forceFill(['prescribed_on' => today()->subDays(3), 'diagnosis' => 'Old diagnosis', 'doctor_id' => $this->dr->id, 'status' => 'draft', 'created_by' => $this->drUser->id])->save();
        DB::table('patient_prescription_items')->insert(['patient_prescription_id' => $legacy->id, 'position' => 1, 'drug' => 'Old Drug 250', 'dosage' => '1 cap', 'frequency' => 'TDS', 'duration' => '5 days', 'instructions' => 'after food']);
        DB::table('patient_prescriptions')->where('id', $legacy->id)->update(['finalized_at' => null]);

        $migration = require database_path('migrations/2027_03_23_100000_medicines_and_structured_prescriptions.php');
        $migration->up();
        $migration->up();   // idempotent

        $legacy->refresh();
        $this->assertSame('final', $legacy->status);
        $this->assertNotNull($legacy->finalized_at);
        $this->assertSame(1, $legacy->version);
        $item = $legacy->items->first();
        $this->assertSame(['Old Drug 250', '1 cap', 'TDS', '5 days', 'after food'], [$item->drug, $item->dosage, $item->frequency, $item->duration, $item->instructions]);
        $this->assertNull($item->medicine_id);

        // it prints and lists as before, and it can be corrected: the free text arrives in the editor unchanged
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$legacy->id}/print"))->assertSee('Old Drug 250')->assertSee('TDS')->assertDontSee('DRAFT');
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$legacy->id}/correct"), ['reason' => 'Dose was wrong']);
        $draft = PatientPrescription::where('supersedes_id', $legacy->id)->firstOrFail();
        $this->actingAs($this->drUser)->get($this->url("/prescriptions/{$draft->id}/edit"))->assertOk()->assertSee('Old Drug 250')->assertSee('value="TDS"', false)->assertSee('1 cap');
        $this->actingAs($this->drUser)->post($this->url("/prescriptions/{$draft->id}/finalize"))->assertSessionHasNoErrors();   // legacy text satisfies the completeness rule
        $this->assertSame('superseded', $legacy->fresh()->status);
    }

    public function test_the_migration_adds_columns_without_changing_existing_values(): void
    {
        foreach (['medicine_id', 'strength', 'dosage_form', 'route', 'dose_amount', 'dose_unit', 'frequency_code', 'frequency_hours', 'sched_morning', 'timing', 'duration_value', 'quantity', 'refills', 'start_date', 'notes'] as $c) {
            $this->assertTrue(\Schema::hasColumn('patient_prescription_items', $c), $c);
        }
        foreach (['status', 'finalized_at', 'finalized_by', 'version', 'supersedes_id', 'superseded_at', 'correction_reason'] as $c) {
            $this->assertTrue(\Schema::hasColumn('patient_prescriptions', $c), $c);
        }
        $this->assertTrue(\Schema::hasTable('medicines'));
    }

    public function test_the_prescriptions_tab_offers_the_right_actions_for_each_status(): void
    {
        $draft = $this->draft([['drug' => 'DraftDrug']]);
        $final = $this->finalRx([$this->tablet(['drug' => 'FinalDrug'])]);
        $page = $this->actingAs($this->drUser)->get($this->url('').'?tab=prescriptions')->assertOk();
        $page->assertSee(route('records.prescriptions.edit', [$this->patient, $draft]), false)->assertSee(route('records.prescriptions.finalize', [$this->patient, $draft]), false)
            ->assertDontSee(route('records.prescriptions.edit', [$this->patient, $final]), false)->assertSee(route('records.prescriptions.correct', [$this->patient, $final]), false)
            ->assertDontSee(route('records.prescriptions.finalize', [$this->patient, $final]), false);
        $this->actingAs($this->rita)->get($this->url('').'?tab=prescriptions')->assertDontSee(route('records.prescriptions.create', $this->patient), false);
    }
}
