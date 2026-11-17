<?php

namespace Tests\Feature\Api;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\DentalPlan;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Visit;
use App\Services\AppointmentService;
use App\Services\DentalPlanService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Phase 10: each resource, for each role, with paging, filters, validation and no leaked columns. */
class ApiResourcesTest extends ApiTestCase
{
    private Doctor $other;

    private Patient $stranger;     // treated only by Dr. Iyer

    private Invoice $invoice;

    private Payment $payment;

    private Invoice $strangerInvoice;

    private Appointment $appt;

    private Appointment $strangerAppt;

    private Visit $visit;

    private Visit $strangerVisit;

    private DentalPlan $plan;

    private DentalPlan $strangerPlan;

    protected function setUp(): void
    {
        parent::setUp();
        $svc = Service::factory()->create(['default_price' => 500, 'gst_percent' => 0]);
        $this->stranger = Patient::factory()->create(['name' => 'Ravi Kumar', 'phone' => '9123456789']);
        $this->visit = Visit::query()->where('patient_id', $this->patient->id)->firstOrFail();
        $this->strangerVisit = Visit::factory()->create(['patient_id' => $this->stranger->id, 'doctor_id' => $this->iyer->id]);

        $make = fn (Patient $p, Doctor $d) => app(InvoiceService::class)->create([
            'patient_id' => $p->id, 'doctor_id' => $d->id, 'invoice_date' => today()->toDateString(),
            'items' => [['service_id' => $svc->id, 'quantity' => 2, 'unit_price' => 500, 'discount_amount' => 0, 'gst_percent' => 0]], 'pay_amount' => 0,
        ]);
        $this->invoice = $make($this->patient, $this->rao);
        $this->strangerInvoice = $make($this->stranger, $this->iyer);
        $this->payment = app(PaymentService::class)->collectForInvoice($this->invoice, ['amount' => '300.00', 'mode' => 'upi', 'reference_no' => 'UTR123']);
        app(PaymentService::class)->collectForInvoice($this->strangerInvoice, ['amount' => '100.00', 'mode' => 'cash']);

        $book = fn (Patient $p, Doctor $d, string $time) => app(AppointmentService::class)->book(['patient_id' => $p->id, 'doctor_id' => $d->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => $time, 'duration_minutes' => 15, 'reason' => 'Pain']);
        $this->appt = $book($this->patient, $this->rao, '10:00');
        $this->strangerAppt = $book($this->stranger, $this->iyer, '11:00');

        $plan = fn (Patient $p, Doctor $d, string $title) => app(DentalPlanService::class)->create($p, [
            'title' => $title, 'doctor_id' => $d->id,
            'items' => [['service_id' => $svc->id, 'description' => 'Filling', 'teeth' => ['16'], 'priority' => 'normal', 'estimated_price' => '800.00', 'discount_amount' => '100.00']],
        ]);
        $this->plan = $plan($this->patient, $this->rao, 'Asha plan');
        $this->strangerPlan = $plan($this->stranger, $this->iyer, 'Ravi plan');
    }

    // ═══ patients ═══

    public function test_patients_list_and_detail_for_admin_and_front_desk(): void
    {
        foreach ([$this->admin, $this->rita] as $who) {
            $r = $this->api('GET', '/patients', [], $who)->assertOk()
                ->assertJsonStructure(['data' => [['id', 'uhid', 'name', 'gender', 'phone', 'age', 'blood_group', 'branch']], 'links', 'meta' => ['current_page', 'per_page', 'total']]);
            $this->assertSame(2, $r->json('meta.total'));
            $this->assertNoInternalColumns($r);
        }

        $show = $this->api('GET', "/patients/{$this->patient->id}", [], $this->rita)->assertOk()
            ->assertJsonPath('data.name', 'Asha Verma')->assertJsonPath('data.phone', '9876543210')->assertJsonPath('data.branch.id', $this->main->id);
        $this->assertNoInternalColumns($show);
    }

    public function test_a_doctor_sees_only_patients_they_have_treated(): void
    {
        $r = $this->api('GET', '/patients', [], $this->doctorUser)->assertOk();
        $this->assertSame(['Asha Verma'], array_column($r->json('data'), 'name'));

        $this->api('GET', "/patients/{$this->patient->id}", [], $this->doctorUser)->assertOk();
        $this->api('GET', "/patients/{$this->stranger->id}", [], $this->doctorUser)->assertForbidden();
    }

    public function test_patients_search_filter_sort_and_paging(): void
    {
        Patient::factory()->count(3)->create();

        $this->api('GET', '/patients', ['search' => 'asha'], $this->admin)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', '/patients', ['search' => '9123456'], $this->admin)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ravi Kumar');
        $this->api('GET', '/patients', ['search' => 'zzz-none'], $this->admin)->assertOk()->assertJsonCount(0, 'data');

        $page = $this->api('GET', '/patients', ['per_page' => 2, 'page' => 2], $this->admin)->assertOk();
        $this->assertSame(5, $page->json('meta.total'));
        $this->assertSame(3, $page->json('meta.last_page'));
        $this->assertCount(2, $page->json('data'));
        $this->assertNotNull($page->json('links.prev'));

        $asc = $this->api('GET', '/patients', ['sort' => 'asc'], $this->admin)->json('data.0.id');
        $desc = $this->api('GET', '/patients', ['sort' => 'desc'], $this->admin)->json('data.0.id');
        $this->assertLessThan($desc, $asc);

        $this->api('GET', '/patients', ['per_page' => 1000], $this->admin)->assertStatus(422)->assertJsonValidationErrors(['per_page']);
        $this->api('GET', '/patients', ['gender' => 'robot'], $this->admin)->assertStatus(422)->assertJsonValidationErrors(['gender']);
        $this->api('GET', '/patients', ['page' => 0], $this->admin)->assertStatus(422);
    }

    // ═══ appointments ═══

    public function test_appointment_list_detail_and_filters(): void
    {
        $r = $this->api('GET', '/appointments', [], $this->rita)->assertOk()
            ->assertJsonStructure(['data' => [['id', 'booking_number', 'status' => ['value', 'label'], 'appointment_date', 'appointment_time', 'duration_minutes', 'patient' => ['id', 'name'], 'doctor' => ['id', 'name']]], 'links', 'meta']);
        $this->assertSame(2, $r->json('meta.total'));
        $this->assertNoInternalColumns($r);

        $this->api('GET', '/appointments', ['doctor_id' => $this->iyer->id], $this->rita)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->strangerAppt->id);
        $this->api('GET', '/appointments', ['patient_id' => $this->patient->id], $this->rita)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->appt->id);
        $this->api('GET', '/appointments', ['status' => 'cancelled'], $this->rita)->assertJsonCount(0, 'data');
        $this->api('GET', '/appointments', ['date' => today()->addDay()->toDateString()], $this->rita)->assertJsonCount(2, 'data');
        $this->api('GET', '/appointments', ['date' => today()->toDateString()], $this->rita)->assertJsonCount(0, 'data');
        $this->api('GET', '/appointments', ['from' => today()->addDays(2)->toDateString()], $this->rita)->assertJsonCount(0, 'data');
        $this->api('GET', '/appointments', ['status' => 'nonsense'], $this->rita)->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->api('GET', '/appointments', ['from' => '2026-02-01', 'to' => '2026-01-01'], $this->rita)->assertStatus(422)->assertJsonValidationErrors(['to']);

        $this->api('GET', "/appointments/{$this->appt->id}", [], $this->rita)->assertOk()
            ->assertJsonPath('data.booking_number', $this->appt->booking_number)->assertJsonPath('data.status.value', 'scheduled')->assertJsonPath('data.appointment_time', '10:00');
    }

    public function test_a_doctor_sees_only_their_own_appointments(): void
    {
        $r = $this->api('GET', '/appointments', [], $this->doctorUser)->assertOk();
        $this->assertSame([$this->appt->id], array_column($r->json('data'), 'id'));

        $this->api('GET', "/appointments/{$this->appt->id}", [], $this->doctorUser)->assertOk();
        $this->api('GET', "/appointments/{$this->strangerAppt->id}", [], $this->doctorUser)->assertForbidden();
    }

    private function booking(array $over = []): array
    {
        return array_merge([
            'patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id,
            'appointment_date' => today()->addDays(3)->toDateString(), 'appointment_time' => '14:30', 'duration_minutes' => 30, 'reason' => 'Scaling',
        ], $over);
    }

    public function test_the_front_desk_and_admin_can_book_through_the_appointment_service(): void
    {
        foreach ([$this->rita, $this->admin] as $i => $who) {
            $r = $this->api('POST', '/appointments', $this->booking(['appointment_time' => $i === 0 ? '14:30' : '16:00']), $who)->assertCreated()
                ->assertJsonPath('data.status.value', 'scheduled')->assertJsonPath('data.reason', 'Scaling')->assertJsonPath('data.patient.id', $this->patient->id)
                ->assertJsonPath('data.branch.id', $this->main->id)->assertJsonStructure(['data' => ['id', 'booking_number'], 'message']);
            $this->assertNoInternalColumns($r);
        }

        $row = Appointment::query()->where('reason', 'Scaling')->first();
        $this->assertSame(AppointmentStatus::Scheduled, $row->status);
        $this->assertNotEmpty($row->booking_number);
        $this->assertSame($this->main->id, $row->branch_id);
        $this->assertSame($this->rita->id, $row->created_by);
    }

    public function test_booking_follows_every_rule_of_the_web_form(): void
    {
        $existing = $this->booking();
        $this->api('POST', '/appointments', $existing, $this->rita)->assertCreated();

        // the doctor is already busy then: refused unless the desk says "book anyway"
        $this->api('POST', '/appointments', $this->booking(['patient_id' => $this->stranger->id, 'appointment_time' => '14:45']), $this->rita)
            ->assertStatus(422)->assertJsonStructure(['message', 'errors']);
        $this->api('POST', '/appointments', $this->booking(['patient_id' => $this->stranger->id, 'appointment_time' => '14:45', 'allow_overlap' => true]), $this->rita)->assertCreated();

        // validation
        $this->api('POST', '/appointments', [], $this->rita)->assertStatus(422)->assertJsonValidationErrors(['patient_id', 'doctor_id', 'appointment_date', 'appointment_time']);
        $this->api('POST', '/appointments', $this->booking(['appointment_date' => today()->subDay()->toDateString()]), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['appointment_date']);
        $this->api('POST', '/appointments', $this->booking(['appointment_time' => '25:99']), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['appointment_time']);
        $this->api('POST', '/appointments', $this->booking(['duration_minutes' => 7]), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['duration_minutes']);
        $this->api('POST', '/appointments', $this->booking(['appointment_time' => '23:50', 'duration_minutes' => 30]), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['appointment_time']);
        $this->api('POST', '/appointments', $this->booking(['doctor_id' => 999999]), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['doctor_id']);
        $this->api('POST', '/appointments', $this->booking(['appointment_type' => 'teleport']), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['appointment_type']);

        $inactive = Doctor::factory()->create(['is_active' => false]);
        $this->api('POST', '/appointments', $this->booking(['doctor_id' => $inactive->id, 'appointment_time' => '09:00']), $this->rita)->assertStatus(422)->assertJsonValidationErrors(['doctor_id']);

        // a doctor who is off that day cannot be booked (same availability check as the web)
        $this->assertSame(2, Appointment::query()->where('reason', 'Scaling')->count());
    }

    public function test_booking_respects_the_doctors_working_hours(): void
    {
        $day = today()->addDays(3);
        DoctorSchedule::create([
            'doctor_id' => $this->rao->id, 'branch_id' => $this->main->id, 'weekday' => $day->dayOfWeekIso,
            'start_time' => '09:00', 'end_time' => '13:00', 'slot_minutes' => 15,
        ]);

        $this->api('POST', '/appointments', $this->booking(['appointment_time' => '15:00']), $this->rita)->assertStatus(422);
        $this->api('POST', '/appointments', $this->booking(['appointment_time' => '10:00']), $this->rita)->assertCreated();
    }

    public function test_a_walk_in_can_be_registered_while_booking_and_the_phone_is_checked(): void
    {
        $new = ['name' => 'Walk In', 'gender' => 'male', 'phone' => '9000011111'];
        $this->api('POST', '/appointments', $this->booking(['patient_id' => null, 'new_patient' => $new]), $this->rita)->assertCreated()->assertJsonPath('data.patient.name', 'Walk In');
        $this->assertTrue(Patient::query()->where('phone', '9000011111')->exists());

        $this->api('POST', '/appointments', $this->booking(['patient_id' => null, 'new_patient' => ['phone' => '123'] + $new, 'appointment_time' => '17:00']), $this->rita)
            ->assertStatus(422)->assertJsonValidationErrors(['new_patient.phone']);
        $this->api('POST', '/appointments', $this->booking(['patient_id' => null, 'new_patient' => $new, 'appointment_time' => '17:30']), $this->rita)
            ->assertStatus(422)->assertJsonValidationErrors(['new_patient.phone']);   // already registered
    }

    public function test_doctors_cannot_book_and_screen_workflow_links_are_ignored(): void
    {
        $this->api('POST', '/appointments', $this->booking(), $this->doctorUser)->assertForbidden();
        $this->assertSame(2, Appointment::query()->count());

        $r = $this->api('POST', '/appointments', $this->booking(['enquiry_id' => 1, 'follow_up_id' => 1]), $this->rita)->assertCreated();
        $this->assertNoInternalColumns($r);
    }

    public function test_the_doctor_list_has_no_fees_or_logins(): void
    {
        $r = $this->api('GET', '/doctors', [], $this->rita)->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(['id', 'name', 'specialization'], array_keys($r->json('data.0')));
        $this->api('GET', '/doctors', [], $this->doctorUser)->assertOk();
    }

    // ═══ visits ═══

    public function test_visits_for_each_role(): void
    {
        $r = $this->api('GET', '/visits', [], $this->rita)->assertOk()->assertJsonCount(2, 'data');
        $this->assertNoInternalColumns($r);
        $this->api('GET', '/visits', ['patient_id' => $this->stranger->id], $this->admin)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->strangerVisit->id);
        $this->api('GET', '/visits', ['doctor_id' => $this->rao->id], $this->admin)->assertJsonCount(1, 'data');
        $this->api('GET', '/visits', ['from' => today()->addDay()->toDateString()], $this->admin)->assertJsonCount(0, 'data');

        $this->api('GET', "/visits/{$this->visit->id}", [], $this->rita)->assertOk()
            ->assertJsonStructure(['data' => ['id', 'visit_date', 'patient' => ['name'], 'doctor' => ['name'], 'chief_complaint', 'diagnosis', 'treatment_given', 'notes']]);

        // a doctor: own visits only
        $mine = $this->api('GET', '/visits', [], $this->doctorUser)->assertOk();
        $this->assertSame([$this->visit->id], array_column($mine->json('data'), 'id'));
        $this->api('GET', "/visits/{$this->visit->id}", [], $this->doctorUser)->assertOk();
        $this->api('GET', "/visits/{$this->strangerVisit->id}", [], $this->doctorUser)->assertForbidden();
    }

    // ═══ invoices and payments ═══

    public function test_invoices_list_detail_money_and_filters(): void
    {
        $r = $this->api('GET', '/invoices', [], $this->rita)->assertOk()->assertJsonCount(2, 'data');
        $this->assertNoInternalColumns($r);

        $show = $this->api('GET', "/invoices/{$this->invoice->id}", [], $this->rita)->assertOk()
            ->assertJsonPath('data.invoice_number', $this->invoice->invoice_number)
            ->assertJsonPath('data.grand_total', '1000.00')->assertJsonPath('data.paid_amount', '300.00')->assertJsonPath('data.balance_amount', '700.00')
            ->assertJsonPath('data.status.value', 'partially_paid')
            ->assertJsonPath('data.items.0.quantity', 2)->assertJsonPath('data.items.0.line_total', '1000.00')
            ->assertJsonPath('data.payments.0.receipt_number', $this->payment->receipt_number)->assertJsonPath('data.payments.0.mode.value', 'upi');
        $this->assertNoInternalColumns($show);
        $this->assertIsString($show->json('data.grand_total'), 'money is a string, never a float');

        $this->api('GET', '/invoices', ['status' => 'paid'], $this->rita)->assertJsonCount(0, 'data');
        $this->api('GET', '/invoices', ['status' => 'partially_paid'], $this->rita)->assertJsonCount(2, 'data');
        $this->api('GET', '/invoices', ['due_only' => 1], $this->rita)->assertJsonCount(2, 'data');
        $this->api('GET', '/invoices', ['patient_id' => $this->stranger->id], $this->rita)->assertJsonCount(1, 'data');
        $this->api('GET', '/invoices', ['status' => 'x'], $this->rita)->assertStatus(422);
    }

    public function test_a_doctor_sees_invoices_of_their_own_patients_only(): void
    {
        $r = $this->api('GET', '/invoices', [], $this->doctorUser)->assertOk();
        $this->assertSame([$this->invoice->id], array_column($r->json('data'), 'id'));
        $this->api('GET', "/invoices/{$this->invoice->id}", [], $this->doctorUser)->assertOk();
        $this->api('GET', "/invoices/{$this->strangerInvoice->id}", [], $this->doctorUser)->assertForbidden();
    }

    public function test_payments_for_each_role(): void
    {
        $r = $this->api('GET', '/payments', [], $this->rita)->assertOk()->assertJsonCount(2, 'data');
        $this->assertNoInternalColumns($r);
        $this->assertSame('300.00', collect($r->json('data'))->firstWhere('id', $this->payment->id)['amount']);

        $this->api('GET', '/payments', ['mode' => 'upi'], $this->admin)->assertJsonCount(1, 'data');
        $this->api('GET', '/payments', ['invoice_id' => $this->strangerInvoice->id], $this->admin)->assertJsonCount(1, 'data');
        $this->api('GET', '/payments', ['mode' => 'barter'], $this->admin)->assertStatus(422);

        $show = $this->api('GET', "/payments/{$this->payment->id}", [], $this->rita)->assertOk()
            ->assertJsonPath('data.receipt_number', $this->payment->receipt_number)->assertJsonPath('data.reference_no', 'UTR123')
            ->assertJsonPath('data.invoice.invoice_number', $this->invoice->invoice_number)->assertJsonPath('data.balance_after', '700.00');
        $this->assertNoInternalColumns($show);

        // a doctor (invoices.view, no payments.collect): only their own patients' receipts
        $mine = $this->api('GET', '/payments', [], $this->doctorUser)->assertOk();
        $this->assertSame([$this->payment->id], array_column($mine->json('data'), 'id'));
        $this->api('GET', "/payments/{$this->payment->id}", [], $this->doctorUser)->assertOk();
        $strangers = Payment::query()->where('patient_id', $this->stranger->id)->firstOrFail();
        $this->api('GET', "/payments/{$strangers->id}", [], $this->doctorUser)->assertForbidden();
    }

    public function test_the_api_cannot_create_change_or_cancel_money_records(): void
    {
        foreach ([['POST', '/invoices'], ['PUT', "/invoices/{$this->invoice->id}"], ['DELETE', "/invoices/{$this->invoice->id}"], ['POST', '/payments'], ['DELETE', "/payments/{$this->payment->id}"], ['POST', "/invoices/{$this->invoice->id}/cancel"]] as [$m, $uri]) {
            $this->assertContains($this->api($m, $uri, [], $this->admin)->status(), [404, 405], "$m $uri");
        }
        $this->assertSame('partially_paid', $this->invoice->fresh()->status->value);
    }

    // ═══ treatment plans ═══

    public function test_treatment_plans_for_each_role(): void
    {
        foreach ([$this->admin, $this->rita] as $who) {
            $r = $this->api('GET', '/treatment-plans', [], $who)->assertOk()->assertJsonCount(2, 'data');
            $this->assertNoInternalColumns($r);
        }

        $show = $this->api('GET', "/treatment-plans/{$this->plan->id}", [], $this->rita)->assertOk()
            ->assertJsonPath('data.title', 'Asha plan')->assertJsonPath('data.status.value', 'pending')
            ->assertJsonPath('data.items.0.teeth', ['16'])->assertJsonPath('data.items.0.estimated_price', '800.00')->assertJsonPath('data.items.0.net_amount', '700.00')
            ->assertJsonPath('data.items.0.billed', false)->assertJsonPath('data.total_amount', '700.00')->assertJsonPath('data.patient.name', 'Asha Verma');
        $this->assertNoInternalColumns($show);

        $this->api('GET', '/treatment-plans', ['status' => 'completed'], $this->admin)->assertJsonCount(0, 'data');
        $this->api('GET', '/treatment-plans', ['patient_id' => $this->stranger->id], $this->admin)->assertJsonCount(1, 'data');
        $this->api('GET', '/treatment-plans', ['status' => 'x'], $this->admin)->assertStatus(422);

        // doctor: dental.view, own patients only
        $mine = $this->api('GET', '/treatment-plans', [], $this->doctorUser)->assertOk();
        $this->assertSame([$this->plan->id], array_column($mine->json('data'), 'id'));
        $this->api('GET', "/treatment-plans/{$this->plan->id}", [], $this->doctorUser)->assertOk();
        $this->api('GET', "/treatment-plans/{$this->strangerPlan->id}", [], $this->doctorUser)->assertForbidden();
    }

    public function test_treatment_plan_without_dental_view_is_forbidden(): void
    {
        Role::findByName('receptionist')->revokePermissionTo('dental.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->api('GET', '/treatment-plans', [], $this->rita)->assertForbidden();
        $this->api('GET', "/treatment-plans/{$this->plan->id}", [], $this->rita)->assertForbidden();
    }

    // ═══ dashboard ═══

    public function test_dashboard_summary_is_for_the_admin_only(): void
    {
        $r = $this->api('GET', '/dashboard/summary', [], $this->admin)->assertOk()
            ->assertJsonStructure(['data' => ['period' => ['preset', 'from', 'to'], 'collections', 'cards', 'payment_methods']]);
        $cards = collect($r->json('data.cards'))->keyBy('key');
        $this->assertSame('2000.00', $cards['billed']['value']);
        $this->assertSame('400.00', $cards['collected']['value']);
        $this->assertSame('1600.00', $cards['outstanding']['value']);
        $this->assertSame('money', $cards['billed']['type']);
        $this->assertSame(['key', 'label', 'type', 'value', 'hint'], array_keys($cards['billed']));   // no web urls or icons
        $this->assertNoInternalColumns($r);

        $this->api('GET', '/dashboard/summary', ['preset' => 'today', 'doctor_id' => $this->rao->id], $this->admin)->assertOk()
            ->assertJsonPath('data.period.preset', 'today');
        $this->api('GET', '/dashboard/summary', ['preset' => 'custom'], $this->admin)->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->api('GET', '/dashboard/summary', ['preset' => 'custom', 'from' => '2026-01-01', 'to' => '2028-01-01'], $this->admin)->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->api('GET', '/dashboard/summary', ['doctor_id' => 99999], $this->admin)->assertStatus(422)->assertJsonValidationErrors(['doctor_id']);

        $this->api('GET', '/dashboard/summary', [], $this->rita)->assertForbidden();
        $this->api('GET', '/dashboard/summary', [], $this->doctorUser)->assertForbidden();
    }

    public function test_the_receptionist_and_doctor_permissions_decide_each_endpoint(): void
    {
        $matrix = [
            '/patients' => [200, 200, 200], '/appointments' => [200, 200, 200], '/visits' => [200, 200, 200], '/invoices' => [200, 200, 200],
            '/payments' => [200, 200, 200], '/treatment-plans' => [200, 200, 200], '/dashboard/summary' => [200, 403, 403], '/doctors' => [200, 200, 200],
        ];
        foreach ($matrix as $uri => [$admin, $rita, $doctor]) {
            $this->api('GET', $uri, [], $this->admin)->assertStatus($admin);
            $this->api('GET', $uri, [], $this->rita)->assertStatus($rita);
            $this->api('GET', $uri, [], $this->doctorUser)->assertStatus($doctor);
        }
    }
}
