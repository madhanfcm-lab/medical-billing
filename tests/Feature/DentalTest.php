<?php

namespace Tests\Feature;

use App\Enums\DentalCondition;
use App\Enums\DentalStatus;
use App\Enums\InvoiceStatus;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\DentalAttachment;
use App\Models\DentalFinding;
use App\Models\DentalPlan;
use App\Models\DentalPlanItem;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Services\DentalAttachmentService;
use App\Services\DentalBillingService;
use App\Services\DentalChartService;
use App\Services\DentalPlanService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** Phase 2: tooth chart, treatment plans, billing link, private clinical files, and who may do what. */
class DentalTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private User $admin;

    private User $rita;

    private User $doctorUser;

    private User $otherDoctorUser;

    private Doctor $rao;

    private Doctor $iyer;

    private Patient $patient;

    private Service $filling;

    private Service $crown;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->doctorUser = User::factory()->create()->assignRole('doctor');
        $this->otherDoctorUser = User::factory()->create()->assignRole('doctor');
        $this->rao = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->doctorUser->id, 'consultation_fee' => 0]);
        $this->iyer = Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDoctorUser->id, 'consultation_fee' => 0]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id]);   // Dr. Rao has treated her
        $this->filling = Service::factory()->create(['name' => 'Composite filling', 'default_price' => 1000, 'gst_percent' => 0]);
        $this->crown = Service::factory()->create(['name' => 'Ceramic crown', 'default_price' => 6000, 'gst_percent' => 18]);
    }

    // ─── helpers ───

    private function item(array $over = []): array
    {
        return array_merge(['service_id' => $this->filling->id, 'description' => 'Filling', 'teeth' => ['16'], 'priority' => 'normal', 'estimated_price' => '1000.00', 'discount_amount' => 0], $over);
    }

    private function plan(array $items = [], array $over = [], ?Patient $patient = null): DentalPlan
    {
        return app(DentalPlanService::class)->create($patient ?? $this->patient, array_merge([
            'title' => 'Upper right restoration', 'doctor_id' => $this->rao->id, 'items' => $items ?: [$this->item()],
        ], $over));
    }

    private function url(string $path = '', ?Patient $patient = null): string
    {
        return '/patients/'.($patient ?? $this->patient)->id.'/dental'.$path;
    }

    private function jpg(string $name = 'xray.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 200, 200);
    }

    private function second(): array
    {
        $org = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branch = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branch->organization_id = $org->id;
        $branch->save();
        $admin = User::factory()->create(['organization_id' => $org->id])->assignRole('admin');
        $admin->branches()->attach($branch->id);
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch);
        try {
            $patient = Patient::factory()->create(['name' => 'Beta Patient']);
            $svc = Service::factory()->create(['default_price' => 100]);
            $plan = app(DentalPlanService::class)->create($patient, ['title' => 'Beta plan', 'items' => [$this->item(['service_id' => $svc->id])]]);
            $finding = app(DentalChartService::class)->record($patient, ['tooth' => '11', 'condition' => 'caries']);
        } finally {
            $current->clear();
        }

        return compact('org', 'branch', 'admin', 'patient', 'plan', 'finding');
    }

    // ═══ the chart ═══

    public function test_chart_page_shows_every_permanent_and_primary_tooth_separately(): void
    {
        $html = $this->actingAs($this->admin)->get($this->url())->assertOk()->assertSee('Tooth chart')->getContent();
        foreach ([...range(11, 18), ...range(21, 28), ...range(31, 38), ...range(41, 48), ...range(51, 55), ...range(61, 65), ...range(71, 75), ...range(81, 85)] as $t) {
            $this->assertSame(1, substr_count($html, 'data-tooth="'.$t.'"'), "tooth $t is drawn exactly once");
        }
        $this->assertSame(52, substr_count($html, 'class="dental-tooth '));
    }

    public function test_the_newest_finding_is_the_current_condition_and_the_history_is_kept(): void
    {
        $svc = app(DentalChartService::class);
        $svc->record($this->patient, ['tooth' => '16', 'condition' => 'caries', 'recorded_on' => '2026-10-01']);
        $svc->record($this->patient, ['tooth' => '16', 'condition' => 'filling', 'surfaces' => ['D', 'M', 'O'], 'recorded_on' => '2026-11-01']);

        $t = $svc->chart($this->patient)['16'];
        $this->assertSame('filling', $t['condition']);
        $this->assertCount(2, $t['history']);
        $this->assertSame('MDO', DentalFinding::where('condition', 'filling')->value('surfaces'));
        $this->assertNull($svc->chart($this->patient)['17']['condition']);   // other teeth untouched
    }

    public function test_missing_tooth_is_marked_absent_and_voiding_restores_the_previous_state(): void
    {
        $svc = app(DentalChartService::class);
        $svc->record($this->patient, ['tooth' => '36', 'condition' => 'crown', 'recorded_on' => '2026-10-01']);
        $missing = $svc->record($this->patient, ['tooth' => '36', 'condition' => 'missing', 'recorded_on' => '2026-11-01']);
        $this->assertTrue($svc->chart($this->patient)['36']['absent']);

        $svc->void($missing, 'Entered on the wrong tooth');
        $t = $svc->chart($this->patient)['36'];
        $this->assertSame('crown', $t['condition']);
        $this->assertFalse($t['absent']);
        $this->assertCount(2, $t['history']);                 // the voided entry is still there
        $this->assertTrue($t['history'][0]['voided']);
        $this->assertSame(2, DentalFinding::count());          // nothing was deleted
        $this->expectException(ValidationException::class);
        $svc->void($missing->fresh(), 'again');
    }

    public function test_recording_a_finding_through_the_form_validates_and_saves(): void
    {
        $this->actingAs($this->doctorUser);
        $this->post($this->url('/findings'), ['tooth' => '99', 'condition' => 'caries'])->assertSessionHasErrors('tooth');
        $this->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'nonsense'])->assertSessionHasErrors('condition');
        $this->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'caries', 'recorded_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('recorded_on');
        $this->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'caries', 'surfaces' => ['X']])->assertSessionHasErrors('surfaces.0');
        $this->assertSame(0, DentalFinding::count());

        $this->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'caries', 'surfaces' => ['O'], 'notes' => 'Deep'])
            ->assertRedirect($this->url().'?tooth=16');
        $f = DentalFinding::firstOrFail();
        $this->assertSame(DentalCondition::Caries, $f->condition);
        $this->assertSame($this->rao->id, $f->doctor_id);   // defaults to the signed-in doctor
        $this->assertSame($this->patient->branch_id, $f->branch_id);
    }

    public function test_a_finding_cannot_link_another_patients_visit(): void
    {
        $other = Patient::factory()->create();
        $visit = Visit::factory()->create(['patient_id' => $other->id, 'doctor_id' => $this->rao->id]);
        $this->actingAs($this->admin)->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'caries', 'visit_id' => $visit->id])->assertSessionHasErrors('visit_id');
    }

    public function test_voiding_needs_a_reason_and_keeps_the_entry(): void
    {
        $f = app(DentalChartService::class)->record($this->patient, ['tooth' => '21', 'condition' => 'fractured']);
        $this->actingAs($this->doctorUser)->post($this->url("/findings/{$f->id}/void"), [])->assertSessionHasErrors('reason');
        $this->post($this->url("/findings/{$f->id}/void"), ['reason' => 'Wrong tooth'])->assertRedirect();
        $this->assertNotNull($f->fresh()->voided_at);
        $this->assertSame('Wrong tooth', $f->fresh()->void_reason);
        $this->assertDatabaseHas('dental_findings', ['id' => $f->id]);
    }

    public function test_chart_shows_planned_and_completed_treatments_per_tooth(): void
    {
        $plan = $this->plan([$this->item(['teeth' => ['16', '17'], 'status' => 'planned']), $this->item(['description' => 'Crown', 'teeth' => ['26']])]);
        $done = $plan->items->first();
        app(DentalPlanService::class)->changeStatus($done, DentalStatus::Completed);

        $chart = app(DentalChartService::class)->chart($this->patient);
        $this->assertSame(1, $chart['16']['done']);
        $this->assertSame(1, $chart['17']['done']);
        $this->assertSame(1, $chart['26']['planned']);
        $this->assertSame('Filling', $chart['16']['treatments'][0]['description']);
        $this->assertSame(0, $chart['11']['planned'] + $chart['11']['done']);
    }

    // ═══ treatment plans ═══

    public function test_a_plan_with_several_procedures_can_be_created_through_the_form(): void
    {
        $this->actingAs($this->doctorUser)->get($this->url('/plans/create?tooth=16'))->assertOk()->assertSee('New treatment plan')->assertSee('value="16"', false);

        $res = $this->post($this->url('/plans'), [
            'title' => 'Full mouth', 'doctor_id' => $this->rao->id, 'diagnosis' => 'Multiple caries', 'start_date' => '2026-11-20', 'target_date' => '2026-12-31',
            'items' => [
                ['service_id' => $this->filling->id, 'description' => 'Filling 16', 'teeth' => ['16'], 'priority' => 'high', 'estimated_price' => '1000', 'discount_amount' => '100', 'status' => 'planned'],
                ['service_id' => $this->crown->id, 'description' => 'Crown 26', 'teeth' => ['26', '26'], 'priority' => 'urgent', 'estimated_price' => '6000', 'discount_amount' => ''],
            ],
        ]);
        $plan = DentalPlan::firstOrFail();
        $res->assertRedirect("/patients/{$this->patient->id}/dental/plans/{$plan->id}");

        $this->assertCount(2, $plan->items);
        $this->assertSame(DentalStatus::Planned, $plan->status);   // one approved procedure, the other pending
        $this->assertSame(['26'], $plan->items[1]->teeth);          // de-duplicated
        $this->assertSame(DentalStatus::Pending, $plan->items[1]->status);
        $this->assertSame(690000, $plan->totalPaise());             // 1000 - 100 + 6000
        $this->assertSame($this->patient->branch_id, $plan->branch_id);
        $this->get("/patients/{$this->patient->id}/dental/plans/{$plan->id}")->assertOk()->assertSee('Full mouth')->assertSee('Crown 26')->assertSee('Urgent');
    }

    public function test_plan_validation_messages(): void
    {
        $this->actingAs($this->doctorUser);
        $this->post($this->url('/plans'), ['title' => '', 'items' => []])->assertSessionHasErrors(['title', 'items']);
        $this->post($this->url('/plans'), ['title' => 'X', 'items' => [$this->item(['teeth' => ['77'], 'estimated_price' => '12.345'])]])
            ->assertSessionHasErrors(['items.0.teeth.0', 'items.0.estimated_price']);
        $this->post($this->url('/plans'), ['title' => 'X', 'items' => [$this->item(['service_id' => 999999])]])->assertSessionHasErrors('items.0.service_id');
        $this->post($this->url('/plans'), ['title' => 'X', 'start_date' => '2026-12-10', 'target_date' => '2026-12-01', 'items' => [$this->item()]])->assertSessionHasErrors('target_date');
        $this->post($this->url('/plans'), ['title' => 'X', 'items' => [$this->item(['discount_amount' => '2000'])]])->assertSessionHasErrors('discount_amount');
        $this->assertSame(0, DentalPlan::count());
    }

    public function test_plan_status_follows_its_procedures_across_visits(): void
    {
        $svc = app(DentalPlanService::class);
        $plan = $this->plan([$this->item(['description' => 'A']), $this->item(['description' => 'B', 'teeth' => ['17']])]);
        $this->assertSame(DentalStatus::Pending, $plan->status);
        [$a, $b] = [$plan->items[0], $plan->items[1]];

        $svc->changeStatus($a, DentalStatus::Planned);
        $this->assertSame(DentalStatus::Planned, $plan->fresh()->status);

        $svc->changeStatus($a, DentalStatus::InProgress);
        $this->assertSame(DentalStatus::InProgress, $plan->fresh()->status);

        $visit1 = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id, 'visit_date' => '2026-11-10']);
        $svc->changeStatus($a, DentalStatus::Completed, '2026-11-10', $visit1->id);
        $this->assertSame(DentalStatus::InProgress, $plan->fresh()->status);   // one done, one still open: the plan spans visits
        $this->assertSame($visit1->id, $a->fresh()->visit_id);
        $this->assertSame('2026-11-10', $a->fresh()->completed_on->toDateString());

        $visit2 = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id, 'visit_date' => '2026-11-17']);
        $svc->changeStatus($b, DentalStatus::Completed, '2026-11-17', $visit2->id);
        $this->assertSame(DentalStatus::Completed, $plan->fresh()->status);
        $this->assertSame([$visit1->id, $visit2->id], $plan->items()->pluck('visit_id')->all());

        $svc->changeStatus($b, DentalStatus::InProgress);                       // reopened
        $this->assertNull($b->fresh()->completed_on);
        $this->assertSame(DentalStatus::InProgress, $plan->fresh()->status);
    }

    public function test_cancelling_everything_cancels_the_plan_and_cancel_remaining_keeps_completed_work(): void
    {
        $svc = app(DentalPlanService::class);
        $plan = $this->plan([$this->item(['description' => 'A']), $this->item(['description' => 'B']), $this->item(['description' => 'C'])]);
        $svc->changeStatus($plan->items[0], DentalStatus::Completed);

        $this->actingAs($this->doctorUser)->post($this->url("/plans/{$plan->id}/cancel-remaining"))->assertSessionHas('success');
        $this->assertSame([DentalStatus::Completed, DentalStatus::Cancelled, DentalStatus::Cancelled], $plan->fresh()->items->pluck('status')->all());
        $this->assertSame(DentalStatus::Completed, $plan->fresh()->status);
    }

    public function test_status_can_be_changed_through_the_form_and_completion_date_cannot_be_in_the_future(): void
    {
        $plan = $this->plan();
        $item = $plan->items[0];
        $this->actingAs($this->doctorUser)->post($this->url("/items/{$item->id}/status"), ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->post($this->url("/items/{$item->id}/status"), ['status' => 'completed', 'completed_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('completed_on');
        $this->post($this->url("/items/{$item->id}/status"), ['status' => 'completed'])->assertSessionHas('success');
        $this->assertSame(DentalStatus::Completed, $item->fresh()->status);
        $this->assertSame(today()->toDateString(), $item->fresh()->completed_on->toDateString());
    }

    public function test_items_can_be_added_and_edited_and_pending_prices_are_free_to_change(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->doctorUser)->post($this->url("/plans/{$plan->id}/items"), $this->item(['description' => 'Scaling', 'teeth' => [], 'service_id' => $this->filling->id, 'estimated_price' => '800']))
            ->assertSessionHas('success');
        $this->assertCount(2, $plan->fresh()->items);

        $item = $plan->items[0];
        $this->put($this->url("/items/{$item->id}"), $this->item(['estimated_price' => '1200', 'discount_amount' => '200', 'teeth' => ['16', '17'], 'priority' => 'low']))->assertSessionHas('success');
        $item->refresh();
        $this->assertSame('1200.00', $item->estimated_price);
        $this->assertSame(['16', '17'], $item->teeth);
        $this->assertSame(100000, $item->netPaise());

        $this->put($this->url("/plans/{$plan->id}"), ['title' => 'Renamed', 'doctor_id' => $this->iyer->id])->assertSessionHas('success');
        $this->assertSame('Renamed', $plan->fresh()->title);
    }

    public function test_notes_are_saved_against_plans_and_teeth(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->doctorUser)->post($this->url('/notes'), ['type' => 'procedure', 'body' => 'Isolated with rubber dam.', 'tooth' => '16', 'dental_plan_id' => $plan->id])->assertSessionHas('success');
        $this->post($this->url('/notes'), ['type' => 'bad', 'body' => ''])->assertSessionHasErrors(['type', 'body']);
        $this->get($this->url())->assertOk()->assertSee('Isolated with rubber dam.');
        $this->get($this->url("/plans/{$plan->id}"))->assertSee('Isolated with rubber dam.');
        $other = $this->plan(patient: Patient::factory()->create());
        $this->post($this->url('/notes'), ['type' => 'treatment', 'body' => 'x', 'dental_plan_id' => $other->id])->assertSessionHasErrors('dental_plan_id');   // not this patient's plan
    }

    // ═══ billing ═══

    public function test_approved_procedures_become_one_invoice_through_the_invoice_service(): void
    {
        $plan = $this->plan([
            $this->item(['description' => 'Filling 16', 'estimated_price' => '1000', 'discount_amount' => '100', 'status' => 'planned']),
            $this->item(['description' => 'Crown 26', 'service_id' => $this->crown->id, 'teeth' => ['26'], 'estimated_price' => '6000', 'status' => 'planned']),
        ]);
        $this->actingAs($this->rita);
        $res = $this->post($this->url('/bill'), ['items' => $plan->items->pluck('id')->all()]);

        $invoice = Invoice::firstOrFail();
        $res->assertRedirect("/invoices/{$invoice->id}");
        // 900 (after item discount) + 6000 + 18% GST on the crown = 6900 + 1080
        $this->assertSame('6900.00', $invoice->subtotal);
        $this->assertSame('1080.00', $invoice->tax_amount);
        $this->assertSame('7980.00', $invoice->grand_total);
        $this->assertSame('7980.00', $invoice->balance_amount);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame($this->patient->id, $invoice->patient_id);
        $this->assertStringStartsWith('INV-', $invoice->invoice_number);
        $this->assertCount(2, $invoice->items);
        $this->assertSame('Composite filling', $invoice->items[0]->description);   // the bill uses the catalogue name; the plan keeps the tooth

        foreach ($plan->fresh()->items as $i => $item) {
            $this->assertSame($invoice->id, $item->invoice_id);
            $this->assertSame($invoice->items[$i]->id, $item->invoice_item_id);   // line N belongs to procedure N
        }
        $this->get("/patients/{$this->patient->id}/dental/plans/{$plan->id}")->assertOk()->assertSee($invoice->invoice_number);
    }

    public function test_a_procedure_cannot_be_billed_twice_and_unapproved_ones_cannot_be_billed(): void
    {
        $plan = $this->plan([$this->item(['status' => 'planned']), $this->item(['description' => 'Not agreed yet'])]);
        [$approved, $pending] = [$plan->items[0], $plan->items[1]];
        $billing = app(DentalBillingService::class);

        try {
            $billing->bill($this->patient, [$pending->id]);
            $this->fail('pending procedure was billed');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Only approved', $e->errors()['items'][0]);
        }

        $billing->bill($this->patient, [$approved->id]);
        try {
            $billing->bill($this->patient, [$approved->id]);
            $this->fail('procedure billed twice');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('already on bill', $e->errors()['items'][0]);
        }
        $this->assertSame(1, Invoice::count());

        // the same through the HTTP layer
        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$approved->id]])->assertSessionHasErrors('items');
        $this->assertSame(1, Invoice::count());
    }

    public function test_billing_a_procedure_with_no_price_is_refused_and_nothing_is_created(): void
    {
        $plan = $this->plan([$this->item(['estimated_price' => '0', 'status' => 'planned'])]);
        $this->expectException(ValidationException::class);
        try {
            app(DentalBillingService::class)->bill($this->patient, [$plan->items[0]->id]);
        } finally {
            $this->assertSame(0, Invoice::count());
        }
    }

    public function test_a_cancelled_invoice_frees_its_procedures_to_be_billed_again(): void
    {
        $plan = $this->plan([$this->item(['status' => 'planned'])]);
        $item = $plan->items[0];
        $first = app(DentalBillingService::class)->bill($this->patient, [$item->id]);
        $this->assertFalse($item->fresh()->load('invoice')->isBillable());

        app(InvoiceService::class)->cancel($first, 'Raised by mistake', $this->admin);
        $this->assertTrue($item->fresh()->load('invoice')->isBillable());

        $second = app(DentalBillingService::class)->bill($this->patient, [$item->id]);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($second->id, $item->fresh()->invoice_id);
    }

    public function test_a_billed_procedure_is_frozen_and_cannot_be_cancelled_or_reset_but_the_invoice_is_untouched(): void
    {
        $plan = $this->plan([$this->item(['status' => 'planned', 'estimated_price' => '1000'])]);
        $item = $plan->items[0];
        $invoice = app(DentalBillingService::class)->bill($this->patient, [$item->id]);
        $before = $invoice->fresh()->only(['subtotal', 'tax_amount', 'grand_total', 'balance_amount']);

        $this->actingAs($this->doctorUser);
        $this->put($this->url("/items/{$item->id}"), $this->item(['estimated_price' => '5000']))->assertSessionHasErrors('estimated_price');
        $this->put($this->url("/items/{$item->id}"), $this->item(['service_id' => $this->crown->id]))->assertSessionHasErrors('estimated_price');
        $this->post($this->url("/items/{$item->id}/status"), ['status' => 'cancelled'])->assertSessionHasErrors('status');
        $this->post($this->url("/items/{$item->id}/status"), ['status' => 'pending'])->assertSessionHasErrors('status');
        $this->post($this->url("/plans/{$plan->id}/cancel-remaining"));
        $this->assertSame(DentalStatus::Planned, $item->fresh()->status);

        $this->post($this->url("/items/{$item->id}/status"), ['status' => 'completed'])->assertSessionHas('success');   // doing the work is fine
        $this->put($this->url("/items/{$item->id}"), $this->item(['description' => 'Filling 16 (distal)', 'estimated_price' => '1000']))->assertSessionHas('success');   // wording is fine
        $this->assertSame($before, $invoice->fresh()->only(['subtotal', 'tax_amount', 'grand_total', 'balance_amount']));
    }

    public function test_a_dental_bill_is_paid_through_the_normal_payment_service(): void
    {
        $plan = $this->plan([$this->item(['status' => 'planned', 'estimated_price' => '1000'])]);
        $invoice = app(DentalBillingService::class)->bill($this->patient, [$plan->items[0]->id]);

        app(PaymentService::class)->collectForInvoice($invoice, ['amount' => '400', 'mode' => 'cash', 'payment_date' => today()->toDateString()]);
        $invoice->refresh();
        $this->assertSame('400.00', $invoice->paid_amount);
        $this->assertSame('600.00', $invoice->balance_amount);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame($invoice->id, $plan->items[0]->fresh()->invoice_id);   // the link survives payment
    }

    public function test_billing_follows_invoice_permissions_the_doctor_cannot_bill(): void
    {
        $plan = $this->plan([$this->item(['status' => 'planned'])]);
        $ids = ['items' => [$plan->items[0]->id]];
        $this->actingAs($this->doctorUser)->post($this->url('/bill'), $ids)->assertForbidden();
        $this->assertSame(0, Invoice::count());
        $this->actingAs($this->doctorUser)->get($this->url())->assertOk()->assertDontSee('Create bill');
        $this->actingAs($this->rita)->get($this->url())->assertOk()->assertSee('Create bill')->assertSee('to bill');
        $this->actingAs($this->admin)->post($this->url('/bill'), $ids)->assertRedirect();
    }

    public function test_another_patients_procedure_cannot_be_billed_through_this_patient(): void
    {
        $other = Patient::factory()->create();
        $plan = $this->plan([$this->item(['status' => 'planned'])], patient: $other);
        $this->actingAs($this->admin)->post($this->url('/bill'), ['items' => [$plan->items[0]->id]])->assertSessionHasErrors('items.0');
        $this->assertSame(0, Invoice::count());
    }

    public function test_billing_must_be_given_at_least_one_procedure(): void
    {
        $this->actingAs($this->admin)->post($this->url('/bill'), [])->assertSessionHasErrors('items');
    }

    // ═══ attachments: private files ═══

    public function test_an_xray_is_stored_privately_and_only_served_through_the_authorized_route(): void
    {
        $this->actingAs($this->doctorUser)->post($this->url('/attachments'), ['kind' => 'xray', 'title' => 'OPG', 'tooth' => '36', 'file' => $this->jpg()])->assertSessionHasNoErrors();
        $a = DentalAttachment::firstOrFail();

        $this->assertNotNull($a->path);
        Storage::disk('local')->assertExists($a->path);
        $this->assertStringStartsWith("dental/{$this->patient->organization_id}/{$this->patient->id}/", $a->path);
        $this->assertStringNotContainsString('xray', $a->path);                          // random name, never the client's
        $this->assertFalse(Storage::disk('public')->exists($a->path));                   // not on the public disk
        $this->assertSame('image/jpeg', $a->mime);

        $page = $this->get($this->url())->assertOk()->getContent();
        $this->assertStringNotContainsString($a->path, $page);                           // the page never reveals the storage path
        $this->assertStringNotContainsString('/storage/', $page);

        $res = $this->get($this->url("/attachments/{$a->id}"))->assertOk();
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline', $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get($this->url("/attachments/{$a->id}?download=1"))->headers->get('Content-Disposition'));
    }

    public function test_attachment_access_by_role_and_by_doctor(): void
    {
        $a = app(DentalAttachmentService::class)->store($this->patient, ['kind' => 'photo', 'title' => 'Smile'], $this->jpg('s.jpg'));
        $path = $this->url("/attachments/{$a->id}");

        $this->actingAs($this->admin)->get($path)->assertOk();
        $this->actingAs($this->doctorUser)->get($path)->assertOk();
        $this->actingAs($this->rita)->get($path)->assertForbidden();                                   // front desk: no clinical files
        $this->actingAs($this->otherDoctorUser)->get($path)->assertForbidden();     // not their patient

        // the receptionist sees the chart but neither the files tab nor an upload form
        $this->actingAs($this->rita)->get($this->url())->assertOk()->assertDontSee('X-rays, photos');
        $this->post($this->url('/attachments'), ['kind' => 'xray', 'title' => 'x', 'file' => $this->jpg()])->assertForbidden();
    }

    public function test_file_type_and_size_are_validated(): void
    {
        $this->actingAs($this->doctorUser);
        $bad = ['kind' => 'xray', 'title' => 'x'];
        $this->post($this->url('/attachments'), $bad + ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('file');
        $this->post($this->url('/attachments'), $bad + ['file' => UploadedFile::fake()->create('page.html', 10, 'text/html')])->assertSessionHasErrors('file');
        $this->post($this->url('/attachments'), $bad + ['file' => UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post($this->url('/attachments'), $bad)->assertSessionHasErrors('file');                      // an X-ray needs a file
        $this->post($this->url('/attachments'), ['kind' => 'nope', 'title' => '', 'file' => $this->jpg()])->assertSessionHasErrors(['kind', 'title']);
        $this->assertSame(0, DentalAttachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post($this->url('/attachments'), $bad + ['file' => UploadedFile::fake()->create('report.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame('application/pdf', DentalAttachment::firstOrFail()->mime);
    }

    public function test_a_consent_can_be_recorded_without_a_file_but_needs_a_signer(): void
    {
        $this->actingAs($this->doctorUser);
        $this->post($this->url('/attachments'), ['kind' => 'consent', 'title' => 'Root canal consent'])->assertSessionHasErrors('signed_by');
        $this->post($this->url('/attachments'), ['kind' => 'consent', 'title' => 'Root canal consent', 'signed_by' => 'Asha Verma'])->assertSessionHasNoErrors();
        $c = DentalAttachment::firstOrFail();
        $this->assertFalse($c->hasFile());
        $this->get($this->url("/attachments/{$c->id}"))->assertNotFound();                  // nothing to serve
        $this->get($this->url())->assertSee('Root canal consent')->assertSee('Recorded without a file');
    }

    public function test_archiving_keeps_the_row_and_the_file_but_removes_it_from_the_list(): void
    {
        $a = app(DentalAttachmentService::class)->store($this->patient, ['kind' => 'before', 'title' => 'Before whitening'], $this->jpg());
        $this->actingAs($this->doctorUser)->delete($this->url("/attachments/{$a->id}"))->assertRedirect();
        $this->assertSoftDeleted('dental_attachments', ['id' => $a->id]);
        Storage::disk('local')->assertExists($a->path);
        $this->get($this->url())->assertDontSee('Before whitening');

        $b = app(DentalAttachmentService::class)->store($this->patient, ['kind' => 'before', 'title' => 'Second'], $this->jpg());
        $this->actingAs($this->rita)->delete($this->url("/attachments/{$b->id}"))->assertForbidden();
        $this->assertNull($b->fresh()->deleted_at);
    }

    public function test_an_attachment_cannot_be_opened_under_another_patients_url(): void
    {
        $a = app(DentalAttachmentService::class)->store($this->patient, ['kind' => 'photo', 'title' => 'x'], $this->jpg());
        $other = Patient::factory()->create();
        Visit::factory()->create(['patient_id' => $other->id, 'doctor_id' => $this->rao->id]);
        $this->actingAs($this->doctorUser)->get($this->url("/attachments/{$a->id}", $other))->assertNotFound();
    }

    // ═══ authorization ═══

    public function test_receptionist_can_look_but_not_change_clinical_records(): void
    {
        $plan = $this->plan();
        $item = $plan->items[0];
        $this->actingAs($this->rita);
        $this->get($this->url())->assertOk()->assertDontSee('Record a finding');
        $this->get($this->url("/plans/{$plan->id}"))->assertOk()->assertDontSee('Edit plan');
        $this->get('/dental/plans')->assertOk();

        $this->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'caries'])->assertForbidden();
        $this->post($this->url('/notes'), ['type' => 'treatment', 'body' => 'x'])->assertForbidden();
        $this->get($this->url('/plans/create'))->assertForbidden();
        $this->post($this->url('/plans'), ['title' => 'x', 'items' => [$this->item()]])->assertForbidden();
        $this->put($this->url("/plans/{$plan->id}"), ['title' => 'x'])->assertForbidden();
        $this->post($this->url("/items/{$item->id}/status"), ['status' => 'completed'])->assertForbidden();
        $this->assertSame(DentalStatus::Pending, $item->fresh()->status);
        $this->assertSame(0, DentalFinding::count());
    }

    public function test_a_doctor_only_reaches_dental_records_of_their_own_patients(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->doctorUser)->get($this->url())->assertOk();
        $this->get($this->url("/plans/{$plan->id}"))->assertOk();

        $this->actingAs($this->otherDoctorUser);
        $this->get($this->url())->assertForbidden();
        $this->get($this->url("/plans/{$plan->id}"))->assertForbidden();
        $this->post($this->url('/findings'), ['tooth' => '16', 'condition' => 'caries'])->assertForbidden();
        $this->post($this->url('/plans'), ['title' => 'x', 'items' => [$this->item()]])->assertForbidden();
        $this->post($this->url("/items/{$plan->items[0]->id}/status"), ['status' => 'completed'])->assertForbidden();
        $this->assertSame(1, DentalPlan::count());
    }

    public function test_guests_and_users_without_the_permission_are_turned_away(): void
    {
        $this->get($this->url())->assertRedirect('/login');
        $nobody = User::factory()->create();   // no role at all
        $this->actingAs($nobody)->get($this->url())->assertForbidden();
        $this->get('/dental/plans')->assertForbidden();
    }

    public function test_role_permissions_are_seeded_as_documented(): void
    {
        $this->assertTrue($this->admin->can('dental.manage') && $this->admin->can('dental.files'));
        $this->assertTrue($this->doctorUser->can('dental.view') && $this->doctorUser->can('dental.manage') && $this->doctorUser->can('dental.files'));
        $this->assertTrue($this->rita->can('dental.view'));
        $this->assertFalse($this->rita->can('dental.manage'));
        $this->assertFalse($this->rita->can('dental.files'));
    }

    // ═══ tenant and branch isolation ═══

    public function test_another_customers_dental_records_are_not_found(): void
    {
        $b = $this->second();
        $this->actingAs($this->admin);
        $bp = $b['patient'];

        foreach (["/patients/{$bp->id}/dental", "/patients/{$bp->id}/dental/plans/{$b['plan']->id}", "/patients/{$bp->id}/dental/plans/create"] as $url) {
            $this->get($url)->assertNotFound($url);
        }
        $this->post("/patients/{$bp->id}/dental/findings", ['tooth' => '11', 'condition' => 'caries'])->assertNotFound();
        $this->post("/patients/{$bp->id}/dental/bill", ['items' => [$b['plan']->items[0]->id]])->assertNotFound();
        // ...nor through one of our own patients' URLs
        $this->get($this->url("/plans/{$b['plan']->id}"))->assertNotFound();
        $this->post($this->url("/items/{$b['plan']->items[0]->id}/status"), ['status' => 'completed'])->assertNotFound();
        $this->post($this->url("/findings/{$b['finding']->id}/void"), ['reason' => 'x'])->assertNotFound();
        $this->assertNull($b['finding']->fresh()->voided_at);

        $this->post($this->url('/plans'), ['title' => 'x', 'items' => [$this->item(['service_id' => $b['plan']->items[0]->service_id])]])->assertSessionHasErrors('items.0.service_id');   // their service
        $this->assertSame(0, DentalPlan::withoutGlobalScopes()->where('title', 'x')->count());
    }

    public function test_the_other_customer_cannot_see_ours_and_the_lists_are_separate(): void
    {
        $b = $this->second();
        $mine = $this->plan();
        $att = app(DentalAttachmentService::class)->store($this->patient, ['kind' => 'photo', 'title' => 'x'], $this->jpg());

        $this->actingAs($b['admin']);
        $this->get($this->url())->assertNotFound();
        $this->get($this->url("/plans/{$mine->id}"))->assertNotFound();
        $this->get($this->url("/attachments/{$att->id}"))->assertNotFound();
        $this->get("/patients/{$b['patient']->id}/dental/attachments/{$att->id}")->assertNotFound();

        $cols = ['patient', 'title', 'doctor', 'status', 'progress', 'total', 'target_date', 'actions'];
        $json = $this->dt('/dental/plans', $cols, '', [], ['doctor', 'progress', 'total', 'actions', 'status', 'target_date'], 1);
        $this->assertSame(1, $json->json('recordsTotal'));
        $this->assertStringContainsString('Beta plan', $json->json('data.0.title'));
    }

    public function test_a_branch_user_cannot_reach_dental_records_of_another_branch(): void
    {
        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'is_active' => true]);
        $current = app(CurrentBranch::class);
        $current->set($north, $north);
        try {
            $np = Patient::factory()->create(['name' => 'North Patient']);
            $plan = app(DentalPlanService::class)->create($np, ['title' => 'North plan', 'items' => [$this->item()]]);
            app(DentalChartService::class)->record($np, ['tooth' => '11', 'condition' => 'caries']);
        } finally {
            $current->clear();
        }

        // Rita works in the main branch only
        $this->actingAs($this->rita);
        $this->get("/patients/{$np->id}/dental")->assertNotFound();
        $this->get("/patients/{$np->id}/dental/plans/{$plan->id}")->assertNotFound();
        $this->post("/patients/{$np->id}/dental/bill", ['items' => [$plan->items[0]->id]])->assertNotFound();

        // the admin sees North only after switching to it; the records carry the patient's branch
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => $north->id]);
        $this->get("/patients/{$np->id}/dental")->assertOk()->assertSee('North Patient');
        $this->assertSame($north->id, $plan->branch_id);
        $this->get($this->url())->assertNotFound();   // and a main-branch patient is now out of reach
    }

    public function test_in_all_branches_mode_records_still_belong_to_the_patients_own_branch(): void
    {
        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'is_active' => true]);
        $current = app(CurrentBranch::class);
        $current->set($north, $north);
        try {
            $np = Patient::factory()->create();
        } finally {
            $current->clear();
        }
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => 'all']);
        $this->post("/patients/{$np->id}/dental/findings", ['tooth' => '11', 'condition' => 'caries'])->assertSessionHasNoErrors();
        $this->post("/patients/{$np->id}/dental/plans", ['title' => 'P', 'items' => [$this->item()]])->assertSessionHasNoErrors();

        $this->assertSame($north->id, DentalFinding::withoutGlobalScopes()->firstOrFail()->branch_id);
        $this->assertSame($north->id, DentalPlan::withoutGlobalScopes()->firstOrFail()->branch_id);
        $this->assertSame($north->id, DentalPlanItem::withoutGlobalScopes()->firstOrFail()->branch_id);
    }

    // ═══ lists, timeline, audit ═══

    public function test_the_plans_list_is_server_side_filterable_and_scoped_for_doctors(): void
    {
        $this->plan(over: ['title' => 'Alpha plan']);
        $other = Patient::factory()->create(['name' => 'Someone Else']);
        $this->plan(over: ['title' => 'Beta plan'], patient: $other);   // a patient Dr. Rao has not treated
        $cols = ['patient', 'title', 'doctor', 'status', 'progress', 'total', 'target_date', 'actions'];
        $ns = ['doctor', 'progress', 'total', 'actions', 'status', 'target_date'];

        $this->actingAs($this->admin)->get('/dental/plans')->assertOk()->assertSee('Dental treatment plans');
        $this->assertSame(2, $this->dt('/dental/plans', $cols, '', [], $ns, 1)->json('recordsTotal'));
        $this->assertSame(1, $this->dt('/dental/plans', $cols, 'Alpha', [], $ns, 1)->json('recordsFiltered'));
        $this->assertSame(1, $this->dt('/dental/plans', $cols, 'Someone', [], $ns, 1)->json('recordsFiltered'));
        $this->assertSame(0, $this->dt('/dental/plans', $cols, '', ['status' => 'completed'], $ns, 1)->json('recordsFiltered'));
        $row = $this->dt('/dental/plans', $cols, 'Alpha', [], $ns, 1)->json('data.0');
        $this->assertSame('0 of 1 done', $row['progress']);
        $this->assertSame('₹1,000.00', $row['total']);

        $this->actingAs($this->doctorUser);
        $this->assertSame(1, $this->dt('/dental/plans', $cols, '', [], $ns, 1)->json('recordsTotal'));
        $this->assertSame(1, $this->dt('/dental/plans', $cols, '', [], $ns, 1)->json('recordsFiltered'));
    }

    public function test_the_patient_page_links_to_dental_and_the_timeline_lists_dental_events(): void
    {
        $plan = $this->plan();
        app(DentalPlanService::class)->changeStatus($plan->items[0], DentalStatus::Completed);
        app(DentalChartService::class)->record($this->patient, ['tooth' => '16', 'condition' => 'filling']);

        $this->actingAs($this->doctorUser)->get("/patients/{$this->patient->id}")->assertOk()
            ->assertSee($this->url(), false)->assertSee('Dental plan: Upper right restoration')->assertSee('Dental treatment done: Filling')->assertSee('Tooth 16: Existing filling');
        $this->actingAs($this->rita)->get("/patients/{$this->patient->id}")->assertOk()->assertSee($this->url(), false);   // view-only link

        $nobody = User::factory()->create()->assignRole('receptionist');
        $nobody->revokePermissionTo('dental.view');
        $nobody->roles()->detach();
        $nobody->givePermissionTo('patients.view');
        $this->actingAs($nobody)->get("/patients/{$this->patient->id}")->assertOk()->assertDontSee($this->url(), false)->assertDontSee('Dental plan:');
    }

    public function test_dental_changes_are_audited_and_the_audit_types_are_registered(): void
    {
        $plan = $this->plan();
        app(DentalPlanService::class)->changeStatus($plan->items[0], DentalStatus::Completed);
        $f = app(DentalChartService::class)->record($this->patient, ['tooth' => '16', 'condition' => 'caries']);
        app(DentalChartService::class)->void($f, 'oops');

        foreach (['dental_plan', 'dental_plan_item', 'dental_finding'] as $type) {
            $this->assertTrue(ActivityLog::where('subject_type', $type)->exists(), "$type is audited");
        }
        $this->assertTrue(ActivityLog::where('subject_type', 'dental_plan_item')->where('event', 'completed')->exists());
        $this->assertTrue(ActivityLog::where('subject_type', 'dental_finding')->where('event', 'cancelled')->exists());
        $this->assertSame('Dental plan', ActivityLog::types()['dental_plan']);
        $this->actingAs($this->admin)->get('/audit-log')->assertOk();
    }

    public function test_the_plan_screen_does_not_run_a_query_per_procedure(): void
    {
        $this->plan(array_map(fn ($i) => $this->item(['description' => "Proc $i", 'teeth' => [(string) (11 + $i)]]), range(0, 7)));
        $plan = DentalPlan::firstOrFail();
        $this->actingAs($this->admin);

        \DB::enableQueryLog();
        $this->get($this->url("/plans/{$plan->id}"))->assertOk();
        $few = count(\DB::getQueryLog());
        \DB::flushQueryLog();
        $this->get($this->url())->assertOk();
        $chart = count(\DB::getQueryLog());

        $this->assertLessThan(60, $few);
        $this->assertLessThan(60, $chart);
    }
}
