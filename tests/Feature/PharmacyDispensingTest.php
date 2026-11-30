<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Dispensing;
use App\Models\DispensingLine;
use App\Models\Doctor;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\InventorySupplier;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Services\InventoryPurchaseService;
use App\Services\PharmacyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Phase C: pharmacy dispensing and medicine billing. Prescribing never touches stock; only a confirmed dispensing does; billing is its own step. */
class PharmacyDispensingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pharmacist;

    private User $rita;

    private User $drUser;

    private Patient $patient;

    private Branch $main;

    private InventoryItem $strip;

    private Medicine $medicine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->pharmacist = User::factory()->create(['name' => 'Pia'])->assignRole('pharmacist');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr->id]);

        $this->actingAs($this->admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);
        $this->strip = InventoryItem::create(['sku' => 'PCM', 'name' => 'Paracetamol strip', 'unit' => 'strip', 'min_stock' => 0, 'cost_price' => 20, 'track_batches' => true, 'track_expiry' => true, 'is_active' => true]);
        $this->medicine = $this->linked(['name' => 'Paracetamol', 'strength' => '500 mg', 'pack_size' => 10, 'selling_price' => 2, 'gst_percent' => 12, 'hsn_code' => '3004'], $this->strip);
    }

    private function linked(array $attrs, InventoryItem $item): Medicine
    {
        $m = new Medicine($attrs + ['dosage_form' => 'tablet', 'unit' => 'tablet', 'is_active' => true]);
        $m->forceFill(['inventory_item_id' => $item->id])->save();

        return $m;
    }

    private function receive(string $qty, string $batch, ?string $expiry = null, ?InventoryItem $item = null): void
    {
        app(InventoryPurchaseService::class)->create([
            'supplier_id' => InventorySupplier::firstOrCreate(['name' => 'Depot'], ['is_active' => true])->id, 'purchase_date' => today()->toDateString(),
            'lines' => [['item_id' => ($item ?? $this->strip)->id, 'quantity' => $qty, 'unit_cost' => '20', 'batch_no' => $batch, 'expiry_date' => $expiry ?? today()->addYear()->toDateString()]],
        ], true, $this->main->id);
    }

    private function stockQty(?InventoryItem $item = null): string
    {
        return (string) (InventoryStock::withoutGlobalScopes()->where('item_id', ($item ?? $this->strip)->id)->where('branch_id', $this->main->id)->value('quantity') ?? '0.000');
    }

    private function rx(?array $items = null, bool $final = true): PatientPrescription
    {
        $items ??= [['drug' => 'Paracetamol 500 mg', 'medicine_id' => $this->medicine->id, 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'tds', 'duration_value' => '5', 'duration_unit' => 'days', 'quantity' => '15', 'quantity_unit' => 'tablet']];
        $this->actingAs($this->drUser)->post('/patients/'.$this->patient->id.'/records/prescriptions', ['prescribed_on' => today()->toDateString(), 'diagnosis' => 'Fever', 'items' => $items] + ($final ? ['action' => 'final'] : []))->assertSessionHasNoErrors();

        return PatientPrescription::latest('id')->firstOrFail();
    }

    private function dispense(PatientPrescription $rx, int|string $qty, ?string $key = null, ?User $by = null)
    {
        $item = $rx->items()->first();

        return $this->actingAs($by ?? $this->pharmacist)->post("/pharmacy/prescriptions/{$rx->id}/dispense", ['idempotency_key' => $key ?? bin2hex(random_bytes(8)), 'lines' => [$item->id => ['quantity' => $qty]]]);
    }

    // ─── prescribing is untouched ───

    public function test_prescribing_never_moves_stock_or_creates_a_bill_or_a_dispensing(): void
    {
        $this->receive('10', 'B1');
        $this->rx();

        $this->assertSame('10.000', $this->stockQty());
        $this->assertSame(0, Dispensing::withoutGlobalScopes()->count());
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
        $this->assertSame(0, InventoryMovement::withoutGlobalScopes()->where('type', InventoryMovementType::Dispense->value)->count());
    }

    public function test_a_clinic_without_pharmacy_prescribes_normally_and_the_pharmacy_is_not_there(): void
    {
        $this->actingAs($this->admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '0']);
        $rx = $this->rx();

        $this->assertTrue($rx->isFinal());
        $this->actingAs($this->pharmacist)->get('/pharmacy')->assertNotFound();
        $this->actingAs($this->pharmacist)->get("/pharmacy/prescriptions/{$rx->id}")->assertNotFound();
        $this->dispense($rx, 5)->assertNotFound();
        $this->assertSame(0, Dispensing::withoutGlobalScopes()->count());
    }

    // ─── permissions and eligibility ───

    public function test_only_pharmacy_staff_can_dispense_and_bill(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();

        $this->actingAs($this->rita)->get('/pharmacy')->assertForbidden();
        $this->dispense($rx, 5, null, $this->rita)->assertForbidden();
        $this->dispense($rx, 5, null, $this->drUser)->assertForbidden();
        $this->actingAs($this->pharmacist)->get('/pharmacy')->assertOk()->assertSee('Asha Verma');
        $this->dispense($rx, 5)->assertSessionHasNoErrors();
        $d = Dispensing::firstOrFail();

        $this->actingAs($this->rita)->post("/pharmacy/dispensings/{$d->id}/bill")->assertForbidden();
        $this->assertNull($d->fresh()->invoice_id);
    }

    public function test_only_a_final_prescription_can_be_dispensed(): void
    {
        $this->receive('10', 'B1');
        $draft = $this->rx(null, false);
        $this->dispense($draft, 5)->assertSessionHasErrors('pharmacy');
        $this->assertSame('10.000', $this->stockQty());

        $this->actingAs($this->drUser)->post("/patients/{$this->patient->id}/records/prescriptions/{$draft->id}/finalize")->assertSessionHasNoErrors();
        $this->dispense($draft->fresh(), 5)->assertSessionHasNoErrors();
        $this->assertSame('9.500', $this->stockQty());
    }

    public function test_a_superseded_version_cannot_be_dispensed_but_the_new_one_can(): void
    {
        $this->receive('10', 'B1');
        $old = $this->rx();
        $this->actingAs($this->drUser)->post("/patients/{$this->patient->id}/records/prescriptions/{$old->id}/correct", ['reason' => 'Wrong quantity'])->assertSessionHasNoErrors();
        $draft = PatientPrescription::latest('id')->firstOrFail();
        $this->actingAs($this->drUser)->post("/patients/{$this->patient->id}/records/prescriptions/{$draft->id}/finalize")->assertSessionHasNoErrors();

        $this->assertTrue($old->fresh()->isSuperseded());
        $this->dispense($old->fresh(), 5)->assertSessionHasErrors('pharmacy');
        $this->dispense($draft->fresh(), 5)->assertSessionHasNoErrors();
    }

    // ─── stock ───

    public function test_dispensing_deducts_the_linked_item_in_stock_units_and_records_batch_and_expiry(): void
    {
        $this->receive('10', 'B1', '2030-06-30');
        $rx = $this->rx();
        $this->dispense($rx, 15)->assertSessionHasNoErrors();

        $this->assertSame('8.500', $this->stockQty());   // 15 tablets = 1.5 strips
        $line = DispensingLine::firstOrFail();
        $this->assertSame($this->strip->id, $line->inventory_item_id);
        $this->assertSame(15, $line->quantity);
        $this->assertSame('1.500', $line->stock_quantity);
        $batch = $line->batches()->firstOrFail();
        $this->assertSame('B1', $batch->batch_no);
        $this->assertSame('2030-06-30', $batch->expiry_date->toDateString());
        $this->assertSame('1.500', $batch->stock_quantity);
        $movement = InventoryMovement::withoutGlobalScopes()->findOrFail($batch->movement_id);
        $this->assertSame('dispense', $movement->type->value ?? $movement->type);
        $d = Dispensing::firstOrFail();
        $this->assertSame($this->pharmacist->id, $d->dispensed_by);
        $this->assertSame($rx->id, $d->prescription_id);
        $this->assertSame($this->patient->id, $d->patient_id);
        $this->assertSame(1, ActivityLog::where('event', 'dispensed')->count());
    }

    public function test_partial_dispensing_keeps_exact_remaining_quantities_and_the_total_can_never_exceed_the_prescription(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $svc = app(PharmacyService::class);

        $this->dispense($rx, 10)->assertSessionHasNoErrors();
        $state = $svc->lineState($rx->items()->first());
        $this->assertSame([15, 10, 5], [$state['prescribed'], $state['dispensed'], $state['remaining']]);

        $this->dispense($rx, 6)->assertSessionHasErrors('lines.'.$rx->items()->first()->id);   // only 5 left
        $this->assertSame('9.000', $this->stockQty());
        $this->dispense($rx, 5)->assertSessionHasNoErrors();
        $this->assertSame(0, $svc->lineState($rx->items()->first())['remaining']);
        $this->dispense($rx, 1)->assertSessionHasErrors();   // fully dispensed
        $this->assertSame('8.500', $this->stockQty());
        $this->assertSame(2, Dispensing::count());
    }

    public function test_the_same_confirmation_sent_twice_is_applied_once(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $this->dispense($rx, 5, 'same-key')->assertSessionHasNoErrors();
        $this->dispense($rx, 5, 'same-key')->assertSessionHasNoErrors();

        $this->assertSame(1, Dispensing::count());
        $this->assertSame('9.500', $this->stockQty());
    }

    public function test_insufficient_stock_is_refused_with_nothing_changed_even_when_the_clinic_allows_negative_stock(): void
    {
        $this->actingAs($this->admin);
        Setting::setMany(['inventory_allow_negative' => '1']);
        $this->receive('1', 'B1');   // 1 strip = 10 tablets
        $rx = $this->rx();

        $this->dispense($rx, 15)->assertSessionHasErrors();
        $this->assertSame('1.000', $this->stockQty());
        $this->assertSame(0, Dispensing::withoutGlobalScopes()->count());
        $this->assertSame(0, InventoryMovement::withoutGlobalScopes()->where('type', InventoryMovementType::Dispense->value)->count());

        $this->dispense($rx, 10)->assertSessionHasNoErrors();   // exactly what is there
        $this->assertSame('0.000', $this->stockQty());
        $this->dispense($rx, 5)->assertSessionHasErrors();
        $this->assertSame('0.000', $this->stockQty());
    }

    public function test_the_stock_refusal_names_the_medicine_and_how_much_is_left(): void
    {
        $this->receive('1', 'B1');
        $rx = $this->rx();
        $id = $rx->items()->first()->id;
        $this->dispense($rx, 15)->assertSessionHasErrors(['lines.'.$id]);
        $this->assertStringContainsString('only 10', session('errors')->first('lines.'.$id));
        $this->actingAs($this->pharmacist)->get("/pharmacy/prescriptions/{$rx->id}")->assertOk()->assertSee('Paracetamol 500 mg');
    }

    public function test_a_multi_line_dispensing_is_all_or_nothing(): void
    {
        $this->receive('10', 'B1');
        $other = InventoryItem::create(['sku' => 'IBU', 'name' => 'Ibuprofen strip', 'unit' => 'strip', 'min_stock' => 0, 'cost_price' => 20, 'is_active' => true]);
        $m2 = $this->linked(['name' => 'Ibuprofen', 'strength' => '400 mg', 'pack_size' => 10, 'selling_price' => 3], $other);
        $rx = $this->rx([
            ['drug' => 'Paracetamol', 'medicine_id' => $this->medicine->id, 'quantity' => '10', 'quantity_unit' => 'tablet', 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'bd', 'duration_value' => '5', 'duration_unit' => 'days'],
            ['drug' => 'Ibuprofen', 'medicine_id' => $m2->id, 'quantity' => '10', 'quantity_unit' => 'tablet', 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'bd', 'duration_value' => '5', 'duration_unit' => 'days'],
        ]);
        [$a, $b] = $rx->items()->orderBy('id')->pluck('id')->all();   // the second has no stock

        $this->actingAs($this->pharmacist)->post("/pharmacy/prescriptions/{$rx->id}/dispense", ['idempotency_key' => 'k1', 'lines' => [$a => ['quantity' => 10], $b => ['quantity' => 10]]])->assertSessionHasErrors();
        $this->assertSame('10.000', $this->stockQty());
        $this->assertSame(0, Dispensing::withoutGlobalScopes()->count());
    }

    public function test_expired_batches_are_never_dispensed_and_the_earliest_expiry_goes_first(): void
    {
        $this->receive('1', 'OLD', today()->subDay()->toDateString());
        $rx = $this->rx();
        $this->dispense($rx, 5)->assertSessionHasErrors();   // only expired stock exists
        $this->assertSame('1.000', $this->stockQty());

        $this->receive('2', 'LATE', today()->addYear()->toDateString());
        $this->receive('2', 'SOON', today()->addMonth()->toDateString());
        $this->dispense($rx, 10)->assertSessionHasNoErrors();
        $this->assertSame('SOON', DispensingLine::firstOrFail()->batches()->firstOrFail()->batch_no);
        $this->assertSame('1.000', (string) InventoryBatch::withoutGlobalScopes()->where('batch_no', 'OLD')->value('quantity'));
    }

    public function test_medicines_without_a_linked_stock_item_or_a_price_cannot_be_dispensed(): void
    {
        $this->receive('10', 'B1');
        $this->medicine->forceFill(['inventory_item_id' => null])->save();
        $rx = $this->rx();
        $this->dispense($rx, 5)->assertSessionHasErrors();
        $this->medicine->forceFill(['inventory_item_id' => $this->strip->id, 'selling_price' => null])->save();
        $this->dispense($rx, 5)->assertSessionHasErrors();
        $this->assertSame('10.000', $this->stockQty());
    }

    public function test_a_quantity_that_does_not_convert_to_an_exact_stock_amount_is_refused(): void
    {
        $this->receive('10', 'B1');
        $this->medicine->update(['pack_size' => 3]);   // 1 unit = 0.3333 strip: not exact
        $rx = $this->rx();
        $this->dispense($rx, 1)->assertSessionHasErrors();
        $this->assertSame('10.000', $this->stockQty());
        $this->dispense($rx, 3)->assertSessionHasNoErrors();   // 3 units = exactly 1 strip
        $this->assertSame('9.000', $this->stockQty());
    }

    // ─── billing ───

    public function test_billing_is_a_separate_recorded_step_done_once(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $this->dispense($rx, 10)->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::count());   // dispensing alone bills nothing

        $d = Dispensing::firstOrFail();
        $this->actingAs($this->pharmacist)->post("/pharmacy/dispensings/{$d->id}/bill", ['pay_amount' => 10, 'pay_mode' => 'cash'])->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('pharmacy', $invoice->source);
        $this->assertSame($invoice->id, $d->fresh()->invoice_id);
        $this->assertSame(1, $invoice->items()->count());
        $item = $invoice->items()->firstOrFail();
        $this->assertSame(10, (int) $item->quantity);
        $this->assertSame(DispensingLine::firstOrFail()->id, $item->dispensing_line_id);
        $this->assertEqualsWithDelta(22.4, (float) $invoice->grand_total, 0.001);   // 10 x 2.00 + 12% GST
        $this->assertEqualsWithDelta(10.0, (float) $invoice->paid_amount, 0.001);

        $this->actingAs($this->pharmacist)->post("/pharmacy/dispensings/{$d->id}/bill")->assertSessionHasErrors('billing');
        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, ActivityLog::where('event', 'dispensing billed')->count());
    }

    public function test_each_dispensing_has_its_own_bill_and_the_database_refuses_a_line_billed_twice(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $this->dispense($rx, 5)->assertSessionHasNoErrors();
        $this->dispense($rx, 5)->assertSessionHasNoErrors();
        foreach (Dispensing::all() as $d) {
            $this->actingAs($this->pharmacist)->post("/pharmacy/dispensings/{$d->id}/bill")->assertSessionHasNoErrors();
        }
        $this->assertSame(2, Invoice::count());

        $line = DispensingLine::firstOrFail();
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('invoice_items')->insert(['invoice_id' => Invoice::firstOrFail()->id, 'dispensing_line_id' => $line->id, 'description' => 'dup', 'quantity' => 1, 'unit_price' => 1, 'list_price' => 1, 'line_total' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_taking_payment_while_billing_needs_the_collect_permission(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $this->dispense($rx, 5)->assertSessionHasNoErrors();
        $d = Dispensing::firstOrFail();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'pharmacy_no_cash', 'guard_name' => 'web']);
        $role->givePermissionTo(['dashboard.view', 'pharmacy.view', 'pharmacy.dispense', 'pharmacy.bill', 'invoices.view']);
        $limited = User::factory()->create()->assignRole($role);

        $this->actingAs($limited)->post("/pharmacy/dispensings/{$d->id}/bill", ['pay_amount' => 5, 'pay_mode' => 'cash'])->assertSessionHasErrors('pay_amount');
        $this->assertNull($d->fresh()->invoice_id);
        $this->actingAs($limited)->post("/pharmacy/dispensings/{$d->id}/bill")->assertSessionHasNoErrors();
        $this->assertNotNull($d->fresh()->invoice_id);
    }

    // ─── history, records and isolation ───

    public function test_a_dispensed_prescription_cannot_be_corrected_and_dispensing_records_are_immutable(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $this->dispense($rx, 5)->assertSessionHasNoErrors();

        $this->actingAs($this->drUser)->post("/patients/{$this->patient->id}/records/prescriptions/{$rx->id}/correct", ['reason' => 'Changed my mind'])->assertSessionHasErrors('prescription');
        $this->assertTrue($rx->fresh()->isFinal());
        $this->assertSame(1, PatientPrescription::count());

        $d = Dispensing::firstOrFail();
        $this->expectException(\LogicException::class);
        $d->update(['notes' => 'edited']);
    }

    public function test_dispensing_lines_cannot_be_edited_or_deleted(): void
    {
        $this->receive('10', 'B1');
        $this->dispense($this->rx(), 5)->assertSessionHasNoErrors();
        $line = DispensingLine::firstOrFail();
        try {
            $line->update(['quantity' => 99]);
            $this->fail('A dispensing line was edited.');
        } catch (\LogicException) {
            $this->assertSame(5, $line->fresh()->quantity);
        }
        $this->expectException(\LogicException::class);
        $line->delete();
    }

    public function test_another_clinic_cannot_see_or_dispense_this_prescription(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $this->actingAs($this->admin);
        $pharmB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $pharmB->branches()->attach($branchB->id);
        $this->actingAs($pharmB);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);

        $this->actingAs($pharmB)->get('/pharmacy')->assertOk()->assertDontSee('Asha Verma');
        $this->actingAs($pharmB)->get("/pharmacy/prescriptions/{$rx->id}")->assertNotFound();
        $this->dispense($rx, 5, null, $pharmB)->assertNotFound();
        $this->assertSame('10.000', $this->stockQty());
    }

    public function test_a_prescription_from_another_branch_is_not_available_to_this_branchs_pharmacy(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['branch_id' => $north->id]);
        $this->get('/pharmacy')->assertOk()->assertDontSee('Asha Verma');
        $this->get("/pharmacy/prescriptions/{$rx->id}")->assertNotFound();
        $this->assertSame('10.000', $this->stockQty());
    }

    public function test_validation_rejects_empty_negative_and_fractional_quantities(): void
    {
        $this->receive('10', 'B1');
        $rx = $this->rx();
        $this->dispense($rx, 0)->assertSessionHasErrors('lines');
        $this->dispense($rx, -3)->assertSessionHasErrors();
        $this->dispense($rx, '2.5')->assertSessionHasErrors();
        $this->assertSame(0, Dispensing::count());
        $this->assertSame('10.000', $this->stockQty());
    }

    public function test_the_service_refuses_when_pharmacy_is_off(): void
    {
        $this->actingAs($this->admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '0']);
        $rx = $this->rx();
        $this->expectException(ValidationException::class);
        app(PharmacyService::class)->dispense($rx, [$rx->items()->first()->id => ['quantity' => 1]], 'k');
    }

    public function test_the_catalogue_can_hold_price_gst_hsn_and_pack_size(): void
    {
        $this->actingAs($this->admin)->post('/medicines', ['name' => 'Cetirizine', 'strength' => '10 mg', 'dosage_form' => 'tablet', 'pack_size' => '10', 'selling_price' => '1.50', 'gst_percent' => '12', 'hsn_code' => '3004'])->assertSessionHasNoErrors();
        $m = Medicine::where('name', 'Cetirizine')->firstOrFail();
        $this->assertSame('1.50', (string) $m->selling_price);
        $this->assertSame('3004', $m->hsn_code);
        $this->actingAs($this->admin)->post('/medicines', ['name' => 'Plain', 'pack_size' => ''])->assertSessionHasNoErrors();
        $this->assertEquals(1, Medicine::where('name', 'Plain')->firstOrFail()->pack_size);
        $this->actingAs($this->admin)->post('/medicines', ['name' => 'Bad', 'selling_price' => '-1'])->assertSessionHasErrors('selling_price');
    }
}
