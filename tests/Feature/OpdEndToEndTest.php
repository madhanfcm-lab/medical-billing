<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ServiceCategory;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Dispensing;
use App\Models\Doctor;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\InventorySupplier;
use App\Models\Investigation;
use App\Models\InvestigationItem;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Services\InventoryPurchaseService;
use App\Services\PharmacyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase E: one patient's WHOLE outpatient journey through the real screens' routes, in order, with every claim of the specification checked on
 * the way: register, book, check in, consult (vitals, complaint, diagnosis, notes), prescribe several forms, request a test, complete, bill the
 * consultation, take payments, bill the test, buy and receive stock, dispense (partly, refused when short, refused when expired), bill the medicines,
 * read the history, and finally prove that another clinic and another branch can reach none of it. Prescribing and requesting never moved stock or
 * money; each charge is its own invoice.
 */
class OpdEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    private User $drUser;

    private User $pharmacist;

    private User $tech;

    private Doctor $dr;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $org = Organization::query()->firstOrFail();
        DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
        DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => 'general_medicine', 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine']);

        $this->main = Branch::main();
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create(['name' => 'Dr User'])->assignRole('doctor');
        $this->pharmacist = User::factory()->create(['name' => 'Pia'])->assignRole('pharmacist');
        $this->tech = User::factory()->create(['name' => 'Tara'])->assignRole('lab_technician');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id, 'consultation_fee' => 500]);
    }

    private function linked(string $name, string $form, string $unit, InventoryItem $item, string $price, int $pack): Medicine
    {
        $m = new Medicine(['name' => $name, 'strength' => '500 mg', 'dosage_form' => $form, 'unit' => $unit, 'is_active' => true, 'pack_size' => $pack, 'selling_price' => $price, 'gst_percent' => 0]);
        $m->forceFill(['inventory_item_id' => $item->id])->save();

        return $m;
    }

    private function receive(InventoryItem $item, string $qty, string $batch, string $expiry): void
    {
        app(InventoryPurchaseService::class)->create([
            'supplier_id' => InventorySupplier::firstOrCreate(['name' => 'Depot'], ['is_active' => true])->id, 'purchase_date' => today()->toDateString(),
            'lines' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => '20', 'batch_no' => $batch, 'expiry_date' => $expiry]],
        ], true, $this->main->id);
    }

    private function stock(InventoryItem $item): string
    {
        return (string) InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', $this->main->id)->value('quantity');
    }

    public function test_one_patients_whole_outpatient_journey(): void
    {
        // ═══ set-up the clinic owns: stock items, the catalogue, a billing service and a test ═══
        $this->actingAs($this->admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);
        $stripItem = InventoryItem::create(['sku' => 'PCM', 'name' => 'Paracetamol strip', 'unit' => 'strip', 'min_stock' => 0, 'cost_price' => 20, 'track_batches' => true, 'track_expiry' => true, 'is_active' => true]);
        $vialItem = InventoryItem::create(['sku' => 'CEF', 'name' => 'Ceftriaxone vial', 'unit' => 'vial', 'min_stock' => 0, 'cost_price' => 60, 'track_batches' => true, 'track_expiry' => true, 'is_active' => true]);
        $tablet = $this->linked('Paracetamol', 'tablet', 'tablet', $stripItem, '2', 10);
        $injection = $this->linked('Ceftriaxone', 'injection', 'vial', $vialItem, '120', 1);
        $syrup = new Medicine(['name' => 'Cough syrup', 'strength' => '100 ml', 'dosage_form' => 'syrup', 'unit' => 'bottle', 'is_active' => true]);
        $syrup->save();   // prescribable, but the clinic does not stock it
        $cbcService = Service::create(['name' => 'CBC', 'category' => ServiceCategory::Lab->value, 'default_price' => 350, 'gst_percent' => 0, 'is_active' => true]);
        $cbc = new Investigation(['name' => 'Complete blood count', 'category' => 'laboratory', 'is_active' => true]);
        $cbc->service_id = $cbcService->id;
        $cbc->save();

        // stock: strips in two batches (the earlier expiry must go first), one expired batch that must never be used, and 2 vials
        $this->receive($stripItem, '1', 'OLD-EXPIRED', today()->subDay()->toDateString());
        $this->receive($stripItem, '3', 'LATE', today()->addYear()->toDateString());
        $this->receive($stripItem, '1', 'SOON', today()->addMonth()->toDateString());
        $this->receive($vialItem, '2', 'CEF-1', today()->addYear()->toDateString());
        $this->assertSame('5.000', $this->stock($stripItem));   // 1 expired + 4 usable strips
        $movementsBefore = InventoryMovement::withoutGlobalScopes()->count();

        // ═══ A. register → book → check in → start → vitals/complaint/diagnosis/notes → complete ═══
        $this->actingAs($this->rita)->post('/patients', ['name' => 'Asha Verma', 'gender' => 'female', 'phone' => '9876543210', 'date_of_birth' => '1990-04-01', 'allergies' => 'Penicillin'])->assertSessionHasNoErrors();
        $patient = Patient::where('phone', '9876543210')->firstOrFail();
        $this->assertNotEmpty($patient->uhid);

        $this->actingAs($this->rita)->post('/appointments', ['patient_id' => $patient->id, 'doctor_id' => $this->dr->id, 'appointment_date' => today()->toDateString(), 'appointment_time' => '23:30', 'duration_minutes' => 15, 'reason' => 'Fever'])->assertSessionHasNoErrors();
        $appointment = Appointment::latest('id')->firstOrFail();
        $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);
        $this->actingAs($this->rita)->post("/appointments/{$appointment->id}/check-in")->assertRedirect(route('appointments.queue'));
        $appointment->refresh();
        $this->assertSame(AppointmentStatus::CheckedIn, $appointment->status);
        $visitId = $appointment->visit_id;
        $this->assertNotNull($visitId);

        $this->actingAs($this->drUser)->post("/appointments/{$appointment->id}/start-consultation")->assertRedirect();
        $this->assertSame(AppointmentStatus::InConsultation, $appointment->fresh()->status);

        $consult = ['bp_sys' => 120, 'bp_dia' => 80, 'pulse' => 78, 'temperature' => 100.4, 'complaint' => 'Fever for 3 days', 'diagnosis' => 'Viral fever', 'plan' => 'Rest, fluids, review in 3 days'];
        $this->actingAs($this->drUser)->post("/visits/{$visitId}/consultations/general_medicine", ['action' => 'draft', 'data' => $consult])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::InConsultation, $appointment->fresh()->status, 'a draft never completes the visit');

        // ═══ B + C(1). prescribe several forms: stock and money must not move ═══
        $rx = function (array $items, bool $final) use ($patient) {
            return $this->actingAs($this->drUser)->post("/patients/{$patient->id}/records/prescriptions", ['prescribed_on' => today()->toDateString(), 'visit_id' => $visitId = Visit::latest('id')->value('id'), 'diagnosis' => 'Viral fever', 'items' => $items] + ($final ? ['action' => 'final'] : []));
        };
        $rows = [
            ['drug' => 'Paracetamol 500 mg', 'medicine_id' => $tablet->id, 'dose_amount' => '1', 'dose_unit' => 'tablet', 'frequency_code' => 'tds', 'timing' => 'after_food', 'duration_value' => '5', 'duration_unit' => 'days', 'quantity' => '15', 'quantity_unit' => 'tablet'],
            ['drug' => 'Ceftriaxone 500 mg', 'medicine_id' => $injection->id, 'dosage_form' => 'injection', 'route' => 'im', 'dose_amount' => '1', 'dose_unit' => 'vial', 'frequency_code' => 'od', 'duration_value' => '3', 'duration_unit' => 'days', 'quantity' => '3', 'quantity_unit' => 'vial', 'instructions' => 'Test dose first'],
            ['drug' => 'Cough syrup 100 ml', 'medicine_id' => $syrup->id, 'dosage_form' => 'syrup', 'route' => 'oral', 'dose_amount' => '5', 'dose_unit' => 'ml', 'frequency_code' => 'bd', 'duration_value' => '1', 'duration_unit' => 'weeks', 'quantity' => '1', 'quantity_unit' => 'bottle'],
        ];
        $rx($rows, false)->assertSessionHasNoErrors();
        $draft = PatientPrescription::firstOrFail();
        $this->assertTrue($draft->isDraft());
        $this->assertSame(3, $draft->items()->count());
        $this->actingAs($this->drUser)->put("/patients/{$patient->id}/records/prescriptions/{$draft->id}", ['prescribed_on' => today()->toDateString(), 'diagnosis' => 'Viral fever (edited)', 'items' => $rows, 'action' => 'final'])->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertTrue($draft->isFinal());
        $this->actingAs($this->drUser)->get("/patients/{$patient->id}/records/prescriptions/{$draft->id}/print")->assertOk()->assertSee('Ceftriaxone')->assertSee('Paracetamol');
        $this->actingAs($this->drUser)->get("/patients/{$patient->id}/records?tab=prescriptions")->assertOk()->assertSee('Ceftriaxone');

        $this->assertSame('5.000', $this->stock($stripItem), 'prescribing deducted stock');
        $this->assertSame('2.000', $this->stock($vialItem), 'prescribing deducted stock');
        $this->assertSame($movementsBefore, InventoryMovement::withoutGlobalScopes()->count());
        $this->assertSame(0, Dispensing::withoutGlobalScopes()->count());
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count(), 'a prescription became a sale');

        // ═══ investigations: request, no charge yet ═══
        $this->actingAs($this->drUser)->post("/patients/{$patient->id}/investigations", ['catalogue' => [$cbc->id], 'visit_id' => $visitId, 'clinical_notes' => 'Fever work-up'])->assertSessionHasNoErrors();
        $test = InvestigationItem::firstOrFail();
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count(), 'a test request became a bill');

        // ═══ A (end). complete the consultation; the visit and history carry it ═══
        $this->actingAs($this->drUser)->post("/visits/{$visitId}/consultations/general_medicine", ['action' => 'final', 'data' => $consult])->assertSessionHasNoErrors();
        $this->assertSame(AppointmentStatus::Completed, $appointment->fresh()->status);
        $visit = Visit::findOrFail($visitId);
        $this->assertSame('Fever for 3 days', $visit->chief_complaint);
        $this->assertSame('Viral fever', $visit->diagnosis);
        $consultation = \App\Models\VisitConsultation::where('visit_id', $visitId)->firstOrFail();
        $this->assertSame(120, (int) $consultation->data['bp_sys']);
        $this->assertSame(78, (int) $consultation->data['pulse']);

        // ═══ D(1). consultation bill, partial then full payment, outstanding balance, invoice and receipts ═══
        $this->actingAs($this->rita)->post('/invoices', [
            'patient_id' => $patient->id, 'visit_id' => $visitId, 'doctor_id' => $this->dr->id, 'invoice_date' => today()->toDateString(),
            'items' => [['service_id' => Service::doctorConsultation()->id, 'doctor_fee' => 1, 'quantity' => 1, 'unit_price' => 500, 'discount_amount' => 0, 'gst_percent' => 0]],
            'discount_type' => 'amount', 'discount_value' => 0, 'pay_amount' => 200, 'pay_mode' => 'cash',
        ])->assertSessionHasNoErrors();
        $consultInvoice = Invoice::firstOrFail();
        $this->assertNull($consultInvoice->source);
        $this->assertEqualsWithDelta(500.0, (float) $consultInvoice->grand_total, 0.001);
        $this->assertEqualsWithDelta(300.0, (float) $consultInvoice->balance_amount, 0.001);
        $this->assertSame('partially_paid', $consultInvoice->status->value);
        $this->actingAs($this->rita)->post("/invoices/{$consultInvoice->id}/payments", ['amount' => 300, 'mode' => 'upi', 'reference_no' => 'UPI123', 'payment_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $consultInvoice->refresh();
        $this->assertEqualsWithDelta(0.0, (float) $consultInvoice->balance_amount, 0.001);
        $this->assertSame('paid', $consultInvoice->status->value);
        $this->assertSame(2, Payment::where('invoice_id', $consultInvoice->id)->count());
        foreach (Payment::where('invoice_id', $consultInvoice->id)->get() as $p) {
            $this->actingAs($this->rita)->get("/payments/{$p->id}/receipt")->assertOk()->assertSee($p->receipt_number);
        }
        $this->actingAs($this->rita)->get("/invoices/{$consultInvoice->id}")->assertOk()->assertSee($consultInvoice->invoice_number);
        $this->actingAs($this->rita)->post("/invoices/{$consultInvoice->id}/payments", ['amount' => 1, 'mode' => 'cash', 'payment_date' => today()->toDateString()]);   // nothing left to pay: refused, however it is refused
        $this->assertSame(2, Payment::where('invoice_id', $consultInvoice->id)->count(), 'a paid invoice took another payment');

        // ═══ D(2). the test: result recorded by the technician, billed on its own invoice ═══
        $this->actingAs($this->tech)->post("/patients/{$patient->id}/investigations/items/{$test->id}/result", ['result_summary' => 'Hb 12.1 g/dL', 'result_flag' => 'normal'])->assertSessionHasNoErrors();
        $this->actingAs($this->rita)->post("/patients/{$patient->id}/investigations/bill", ['items' => [$test->id], 'pay_amount' => 100, 'pay_mode' => 'cash'])->assertSessionHasNoErrors();
        $testInvoice = Invoice::where('source', 'investigation')->firstOrFail();
        $this->assertEqualsWithDelta(350.0, (float) $testInvoice->grand_total, 0.001);
        $this->assertEqualsWithDelta(250.0, (float) $testInvoice->balance_amount, 0.001);

        // ═══ C(2). pharmacy: partial dispensing from the right batch, refusals, stock movement ═══
        $item = fn (string $drug) => $draft->items()->where('drug', 'like', $drug.'%')->firstOrFail();
        $line = fn (string $drug, int $qty) => [$item($drug)->id => ['quantity' => $qty]];
        $dispense = fn (array $lines, ?string $key = null) => $this->actingAs($this->pharmacist)->post("/pharmacy/prescriptions/{$draft->id}/dispense", ['idempotency_key' => $key ?? bin2hex(random_bytes(8)), 'lines' => $lines]);

        $dispense($line('Paracetamol', 10) + $line('Ceftriaxone', 3))->assertSessionHasErrors();   // only 2 vials: refused, and NOTHING moved
        $this->assertSame('5.000', $this->stock($stripItem));
        $this->assertSame('2.000', $this->stock($vialItem));
        $this->assertSame(0, Dispensing::withoutGlobalScopes()->count());
        $dispense($line('Cough', 1))->assertSessionHasErrors();   // not stocked

        $dispense($line('Paracetamol', 10) + $line('Ceftriaxone', 2), 'first-visit')->assertSessionHasNoErrors();
        $dispense($line('Paracetamol', 10) + $line('Ceftriaxone', 2), 'first-visit')->assertSessionHasNoErrors();   // the same confirmation again: applied once
        $this->assertSame(1, Dispensing::withoutGlobalScopes()->count());
        $this->assertSame('4.000', $this->stock($stripItem));   // 10 tablets = 1 strip, from the SOONEST usable batch
        $this->assertSame('0.000', $this->stock($vialItem));
        $this->assertSame('0.000', (string) InventoryBatch::withoutGlobalScopes()->where('batch_no', 'SOON')->value('quantity'));
        $this->assertSame('3.000', (string) InventoryBatch::withoutGlobalScopes()->where('batch_no', 'LATE')->value('quantity'));
        $this->assertSame('1.000', (string) InventoryBatch::withoutGlobalScopes()->where('batch_no', 'OLD-EXPIRED')->value('quantity'), 'expired stock was dispensed');
        $this->assertSame(2, InventoryMovement::withoutGlobalScopes()->where('type', 'dispense')->count());

        $dispense($line('Ceftriaxone', 1))->assertSessionHasErrors();   // 1 left on the prescription, 0 in stock
        $dispense($line('Paracetamol', 6))->assertSessionHasErrors();   // only 5 tablets still prescribed
        $dispense($line('Paracetamol', 5), 'second-visit')->assertSessionHasNoErrors();   // the rest: partial dispensing adds up exactly
        $this->assertSame(15, app(PharmacyService::class)->dispensedUnits($item('Paracetamol')->id));

        // ═══ D(3). medicines billed only now, per dispensing, separately; balances add up ═══
        $this->assertSame(2, Invoice::withoutGlobalScopes()->count(), 'dispensing billed by itself');
        foreach (Dispensing::orderBy('id')->get() as $d) {
            $this->actingAs($this->pharmacist)->post("/pharmacy/dispensings/{$d->id}/bill")->assertSessionHasNoErrors();
        }
        $pharmacyInvoices = Invoice::where('source', 'pharmacy')->orderBy('id')->get();
        $this->assertCount(2, $pharmacyInvoices);
        $this->assertEqualsWithDelta(10 * 2 + 2 * 120, (float) $pharmacyInvoices[0]->grand_total, 0.001);   // 10 tablets + 2 vials
        $this->assertEqualsWithDelta(5 * 2, (float) $pharmacyInvoices[1]->grand_total, 0.001);
        $this->actingAs($this->pharmacist)->post("/pharmacy/dispensings/".Dispensing::first()->id.'/bill')->assertSessionHasErrors('billing');   // never billed twice
        $this->assertSame(4, Invoice::withoutGlobalScopes()->count());
        $this->assertSame(0, Invoice::where('source', 'pharmacy')->whereHas('items', fn ($q) => $q->whereNotNull('investigation_item_id'))->count());

        $outstanding = (float) Invoice::where('patient_id', $patient->id)->sum('balance_amount');
        $this->assertEqualsWithDelta(250 + 260 + 10, $outstanding, 0.001);   // unpaid test balance + medicines
        $this->assertEqualsWithDelta(200 + 300 + 100, (float) Payment::where('patient_id', $patient->id)->sum('amount'), 0.001);

        // ═══ A(end). history: the patient's story shows all of it, and nothing was overwritten ═══
        $this->actingAs($this->admin)->get("/patients/{$patient->id}")->assertOk()->assertSee('Investigations:')->assertSee($consultInvoice->invoice_number)->assertSee($testInvoice->invoice_number);
        $this->assertSame(1, Visit::where('patient_id', $patient->id)->count());
        $this->assertSame(1, PatientPrescription::count());
        $this->assertTrue(PatientPrescription::firstOrFail()->isFinal());
        $this->actingAs($this->drUser)->post("/patients/{$patient->id}/records/prescriptions/{$draft->id}/correct", ['reason' => 'Changed my mind'])->assertSessionHasErrors('prescription');   // dispensed: no silent rewrite

        // ═══ E. another clinic and another branch reach none of it ═══
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $dispensing = Dispensing::first();
        foreach ([
            "/patients/{$patient->id}", "/patients/{$patient->id}/records", "/patients/{$patient->id}/investigations", "/appointments/{$appointment->id}", "/visits/{$visitId}",
            "/visits/{$visitId}/consultations/general_medicine", "/patients/{$patient->id}/records/prescriptions/{$draft->id}/print", "/pharmacy/prescriptions/{$draft->id}",
            "/invoices/{$consultInvoice->id}", "/invoices/{$testInvoice->id}", '/payments/'.Payment::first()->id.'/receipt', "/inventory/items/{$stripItem->id}",
        ] as $url) {
            $this->actingAs($adminB)->get($url)->assertNotFound();
        }
        $this->actingAs($adminB)->post("/pharmacy/prescriptions/{$draft->id}/dispense", ['idempotency_key' => 'x', 'lines' => [$draft->items()->first()->id => ['quantity' => 1]]])->assertNotFound();
        $this->actingAs($adminB)->post("/pharmacy/dispensings/{$dispensing->id}/bill")->assertNotFound();
        $this->actingAs($adminB)->post("/patients/{$patient->id}/investigations/bill", ['items' => [$test->id]])->assertNotFound();
        $this->actingAs($adminB)->get('/pharmacy')->assertNotFound();   // pharmacy is a per-clinic setting: off for the other clinic
        $this->actingAs($adminB);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);
        $this->actingAs($adminB)->get('/pharmacy')->assertOk()->assertDontSee('Asha Verma');   // and when on, it lists only that clinic's prescriptions
        $this->actingAs($adminB)->get('/investigations')->assertOk()->assertDontSee('Asha Verma');
        $this->actingAs($adminB)->get('/inventory/items')->assertOk()->assertDontSee('Paracetamol strip');
        $this->actingAs($adminB)->get('/invoices')->assertOk()->assertDontSee($consultInvoice->invoice_number);

        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['branch_id' => $north->id]);
        foreach (["/patients/{$patient->id}", "/pharmacy/prescriptions/{$draft->id}", "/invoices/{$consultInvoice->id}"] as $url) {
            $r = $this->get($url);
            $this->assertContains($r->status(), [404, 403], "$url reachable from another branch");
        }
        // the item catalogue is the clinic's, but the shelf is the branch's: North has none of Main's strips
        $this->assertSame('0.000', (string) (InventoryStock::withoutGlobalScopes()->where('item_id', $stripItem->id)->where('branch_id', $north->id)->value('quantity') ?? '0.000'));
        $this->assertSame('3.500', $this->stock($stripItem), 'Main\'s stock changed');   // 4 strips - 1.5 strips (15 tablets) dispensed in total
    }
}
