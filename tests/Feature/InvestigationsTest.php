<?php

namespace Tests\Feature;

use App\Enums\ServiceCategory;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Investigation;
use App\Models\InvestigationItem;
use App\Models\InvestigationRequest;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase D: internal investigations. Requesting, resulting and billing are separate, audited steps; nothing talks to an outside laboratory. */
class InvestigationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    private User $drUser;

    private User $otherDr;

    private User $tech;

    private Doctor $dr;

    private Patient $patient;

    private Service $cbcService;

    private Investigation $cbc;

    private Investigation $xray;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->otherDr = User::factory()->create()->assignRole('doctor');
        $this->tech = User::factory()->create(['name' => 'Tara'])->assignRole('lab_technician');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->drUser->id]);
        Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDr->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);

        $this->actingAs($this->admin);
        $this->cbcService = Service::create(['name' => 'CBC', 'category' => ServiceCategory::Lab->value, 'default_price' => 300, 'gst_percent' => 0, 'hsn_sac' => '9993', 'is_active' => true]);
        $this->cbc = $this->catalogue('Complete blood count', 'laboratory', $this->cbcService);
        $this->xray = $this->catalogue('Chest X-ray', 'imaging', null);   // no billing service: requestable, not billable
    }

    private function catalogue(string $name, string $category, ?Service $service): Investigation
    {
        $i = new Investigation(['name' => $name, 'category' => $category, 'is_active' => true]);
        $i->service_id = $service?->id;
        $i->save();

        return $i;
    }

    private function url(string $path = '', ?Patient $patient = null): string
    {
        return '/patients/'.($patient ?? $this->patient)->id.'/investigations'.$path;
    }

    private function request(array $over = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->drUser)->post($this->url(), $over + ['catalogue' => [$this->cbc->id, $this->xray->id]]);
    }

    private function item(string $name = 'Complete blood count'): InvestigationItem
    {
        return InvestigationItem::where('name', $name)->latest('id')->firstOrFail();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cbc.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    // ─── permissions ───

    public function test_roles_get_exactly_the_investigation_permissions_they_need(): void
    {
        $this->assertTrue($this->drUser->can('investigations.request') && $this->drUser->can('investigations.result') && $this->drUser->can('investigations.view'));
        $this->assertFalse($this->drUser->can('investigations.bill') || $this->drUser->can('investigations.manage'));
        $this->assertTrue($this->rita->can('investigations.view') && $this->rita->can('investigations.bill'));
        $this->assertFalse($this->rita->can('investigations.request') || $this->rita->can('investigations.result'));
        $this->assertTrue($this->tech->can('investigations.result') && $this->tech->can('patients.view'));
        $this->assertFalse($this->tech->can('investigations.request') || $this->tech->can('investigations.bill') || $this->tech->can('invoices.view'));
        $this->assertTrue($this->admin->can('investigations.manage'));
    }

    public function test_only_people_with_the_permission_can_request_result_or_bill(): void
    {
        $this->request([], $this->rita)->assertForbidden();
        $this->request([], $this->tech)->assertForbidden();
        $this->assertSame(0, InvestigationRequest::count());

        $this->request()->assertSessionHasNoErrors();
        $item = $this->item();
        $this->actingAs($this->rita)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'x'])->assertForbidden();
        $this->actingAs($this->tech)->post($this->url('/bill'), ['items' => [$item->id]])->assertForbidden();
        $this->actingAs($this->drUser)->post($this->url('/bill'), ['items' => [$item->id]])->assertForbidden();
    }

    public function test_a_doctor_cannot_open_or_request_for_a_patient_they_do_not_treat(): void
    {
        $this->actingAs($this->otherDr)->get($this->url())->assertForbidden();
        $this->request([], $this->otherDr)->assertForbidden();
        $this->assertSame(0, InvestigationRequest::count());
    }

    // ─── catalogue ───

    public function test_the_catalogue_is_admin_only_dedupes_and_links_an_existing_billing_service(): void
    {
        $this->actingAs($this->drUser)->get('/investigations/catalogue')->assertForbidden();
        $this->actingAs($this->admin)->post('/investigations/catalogue', ['name' => 'Lipid profile', 'category' => 'laboratory', 'service_id' => $this->cbcService->id, 'preparation' => 'Fasting'])->assertSessionHasNoErrors();
        $this->assertSame($this->cbcService->id, Investigation::where('name', 'Lipid profile')->value('service_id'));
        $this->actingAs($this->admin)->post('/investigations/catalogue', ['name' => ' lipid  PROFILE ', 'category' => 'laboratory'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post('/investigations/catalogue', ['name' => 'Lipid profile', 'category' => 'imaging'])->assertSessionHasNoErrors();   // same name, other type
        $this->actingAs($this->admin)->post('/investigations/catalogue', ['name' => 'Bad', 'category' => 'nonsense'])->assertSessionHasErrors('category');
        $this->actingAs($this->admin)->post('/investigations/catalogue', ['name' => 'Ghost', 'category' => 'laboratory', 'service_id' => 99999])->assertSessionHasErrors('service_id');
        $this->actingAs($this->admin)->get('/investigations/catalogue')->assertOk()->assertSee('Complete blood count');
    }

    // ─── requesting ───

    public function test_requesting_creates_tests_with_a_price_snapshot_and_never_a_bill(): void
    {
        $this->request(['clinical_notes' => 'Fever for 5 days', 'custom' => [['name' => 'Widal test', 'category' => 'laboratory']]])->assertSessionHasNoErrors();

        $this->assertSame(1, InvestigationRequest::count());
        $this->assertSame(0, Invoice::count());
        $this->assertSame(3, InvestigationItem::count());
        $cbc = $this->item();
        $this->assertSame('300.00', (string) $cbc->unit_price);
        $this->assertSame($this->cbcService->id, $cbc->service_id);
        $this->assertSame('requested', $cbc->status->value);
        $this->assertNull($this->item('Chest X-ray')->unit_price);   // no service: no charge
        $this->assertNull($this->item('Widal test')->investigation_id);
        $this->assertSame($this->dr->id, InvestigationRequest::first()->doctor_id);   // a doctor always writes under their own profile
        $this->assertSame(1, ActivityLog::where('subject_type', 'investigation_request')->where('event', 'created')->count());
    }

    public function test_a_later_price_change_does_not_alter_an_earlier_request(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $this->cbcService->update(['default_price' => 999]);
        $this->assertSame('300.00', (string) $this->item()->unit_price);
    }

    public function test_requests_are_validated(): void
    {
        $this->request(['catalogue' => []])->assertSessionHasErrors('tests');
        $this->request(['catalogue' => [99999]])->assertSessionHasErrors('catalogue.0');
        $this->request(['catalogue' => [$this->cbc->id], 'custom' => [['name' => 'Complete blood count', 'category' => 'laboratory'], ['name' => 'X', 'category' => 'bogus']]])->assertSessionHasErrors();
        $this->cbc->update(['is_active' => false]);
        $this->request(['catalogue' => [$this->cbc->id]])->assertSessionHasErrors();
        $this->request(['catalogue' => [$this->xray->id], 'requested_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('requested_on');
        $this->assertSame(0, InvestigationRequest::count());
    }

    public function test_the_same_test_cannot_be_listed_twice_in_one_request(): void
    {
        $this->request(['catalogue' => [$this->xray->id], 'custom' => [['name' => 'chest x-ray', 'category' => 'imaging'], ['name' => 'Chest  X-ray', 'category' => 'imaging']]])->assertSessionHasErrors('tests');
        $this->assertSame(0, InvestigationRequest::count());
    }

    // ─── status and results ───

    public function test_a_test_moves_through_its_statuses_and_a_result_can_be_text_a_file_or_both(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $item = $this->item();

        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/start"))->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $item->fresh()->status->value);
        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/start"))->assertSessionHasErrors('item');   // only a waiting test can be started

        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), [])->assertSessionHasErrors('result_summary');   // nothing to record
        $this->assertSame('in_progress', $item->fresh()->status->value);

        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'Hb 11.2 g/dL', 'result_flag' => 'abnormal', 'file' => $this->pdf()])->assertSessionHasNoErrors();
        $item = $item->fresh();
        $this->assertSame('resulted', $item->status->value);
        $this->assertSame('abnormal', $item->result_flag);
        $this->assertSame($this->tech->id, $item->resulted_by);
        $doc = PatientDocument::firstOrFail();
        $this->assertSame($item->id, $doc->investigation_item_id);
        $this->assertSame('lab_report', $doc->category->value);
        $this->assertSame($this->patient->id, $doc->patient_id);
        Storage::disk('local')->assertExists($doc->path);

        $x = $this->item('Chest X-ray');
        $this->actingAs($this->tech)->post($this->url("/items/{$x->id}/result"), ['file' => $this->pdf()])->assertSessionHasNoErrors();   // a file alone is a result
        $this->assertSame('imaging', PatientDocument::latest('id')->first()->category->value);
    }

    public function test_bad_files_and_flags_are_refused(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $item = $this->item();
        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('file');
        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'x', 'result_flag' => 'bogus'])->assertSessionHasErrors('result_flag');
        $this->assertSame('requested', $item->fresh()->status->value);
        $this->assertSame(0, PatientDocument::count());
    }

    public function test_a_result_can_be_amended_and_the_trail_records_it_without_copying_the_text(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $item = $this->item();
        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'Secret value 1'])->assertSessionHasNoErrors();
        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'Secret value 2'])->assertSessionHasNoErrors();

        $this->assertSame('Secret value 2', $item->fresh()->result_summary);
        $logs = ActivityLog::where('subject_type', 'investigation_item')->where('subject_id', $item->id)->get();
        $this->assertTrue($logs->contains('event', 'resulted'));
        $this->assertStringNotContainsString('Secret value', json_encode($logs->map(fn ($l) => [$l->old_values, $l->new_values])));
    }

    public function test_cancelling_needs_a_reason_and_is_only_for_open_unbilled_tests(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $x = $this->item('Chest X-ray');
        $this->actingAs($this->drUser)->post($this->url("/items/{$x->id}/cancel"), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->drUser)->post($this->url("/items/{$x->id}/cancel"), ['reason' => 'Not needed'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $x->fresh()->status->value);
        $this->actingAs($this->tech)->post($this->url("/items/{$x->id}/result"), ['result_summary' => 'x'])->assertSessionHasErrors('item');
        $this->actingAs($this->drUser)->post($this->url("/items/{$x->id}/cancel"), ['reason' => 'Again'])->assertSessionHasErrors('item');

        $c = $this->item();
        $this->actingAs($this->tech)->post($this->url("/items/{$c->id}/result"), ['result_summary' => 'done'])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->post($this->url("/items/{$c->id}/cancel"), ['reason' => 'Oops'])->assertSessionHasErrors('item');   // resulted
    }

    // ─── billing ───

    public function test_billing_is_a_separate_step_once_per_test_and_marks_the_invoice(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $cbc = $this->item();
        $this->assertSame(0, Invoice::count());

        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$cbc->id], 'pay_amount' => 100, 'pay_mode' => 'cash'])->assertSessionHasNoErrors();
        $inv = Invoice::firstOrFail();
        $this->assertSame('investigation', $inv->source);
        $this->assertSame($this->patient->id, $inv->patient_id);
        $this->assertEqualsWithDelta(300.0, (float) $inv->grand_total, 0.001);
        $this->assertEqualsWithDelta(100.0, (float) $inv->paid_amount, 0.001);
        $line = $inv->items()->firstOrFail();
        $this->assertSame($cbc->id, $line->investigation_item_id);
        $this->assertSame('Complete blood count', $line->description);
        $this->assertSame('9993', $line->hsn_sac);
        $this->assertSame(1, ActivityLog::where('subject_type', 'investigation_request')->where('event', 'billed')->count());

        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$cbc->id]])->assertSessionHasErrors('items');   // already billed
        $this->assertSame(1, Invoice::count());
        $this->actingAs($this->drUser)->post($this->url("/items/{$cbc->id}/cancel"), ['reason' => 'Oops'])->assertSessionHasErrors('item');   // billed: no cancelling
        $this->assertSame('requested', $cbc->fresh()->status->value);
    }

    public function test_unpriced_and_cancelled_tests_cannot_be_billed_and_a_batch_is_all_or_nothing(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $x = $this->item('Chest X-ray');
        $cbc = $this->item();

        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$x->id]])->assertSessionHasErrors('items');
        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$cbc->id, $x->id]])->assertSessionHasErrors('items');
        $this->assertSame(0, Invoice::count());

        $this->actingAs($this->drUser)->post($this->url("/items/{$cbc->id}/cancel"), ['reason' => 'Not needed'])->assertSessionHasNoErrors();
        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$cbc->id]])->assertSessionHasErrors('items');
        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => []])->assertSessionHasErrors('items');
        $this->assertSame(0, Invoice::count());
    }

    public function test_the_database_refuses_a_test_billed_twice(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $cbc = $this->item();
        $this->actingAs($this->rita)->post($this->url('/bill'), ['items' => [$cbc->id]])->assertSessionHasNoErrors();
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('invoice_items')->insert(['invoice_id' => Invoice::firstOrFail()->id, 'investigation_item_id' => $cbc->id, 'description' => 'dup', 'quantity' => 1, 'unit_price' => 1, 'list_price' => 1, 'line_total' => 1]);
    }

    public function test_payment_while_billing_needs_the_collect_permission(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $cbc = $this->item();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'bill_no_cash', 'guard_name' => 'web']);
        $role->givePermissionTo(['patients.view', 'investigations.view', 'investigations.bill', 'invoices.view']);
        $u = User::factory()->create()->assignRole($role);
        $this->actingAs($u)->post($this->url('/bill'), ['items' => [$cbc->id], 'pay_amount' => 50, 'pay_mode' => 'cash'])->assertSessionHasErrors('pay_amount');
        $this->assertSame(0, Invoice::count());
        $this->actingAs($u)->post($this->url('/bill'), ['items' => [$cbc->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    // ─── files, history, screens ───

    public function test_result_files_are_served_only_through_the_authorized_route_and_access_is_logged(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $item = $this->item();
        $this->actingAs($this->tech)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'ok', 'file' => $this->pdf()])->assertSessionHasNoErrors();
        $doc = PatientDocument::firstOrFail();

        $this->actingAs($this->tech)->get($this->url("/items/{$item->id}/files/{$doc->id}"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(1, ActivityLog::where('subject_type', 'records_document')->where('event', 'viewed')->count());
        $this->actingAs($this->otherDr)->get($this->url("/items/{$item->id}/files/{$doc->id}"))->assertForbidden();

        // a document that belongs to a different test is not reachable through this one
        $other = $this->item('Chest X-ray');
        $this->actingAs($this->tech)->get($this->url("/items/{$other->id}/files/{$doc->id}"))->assertNotFound();
    }

    public function test_the_patient_page_queue_and_timeline_show_the_investigations(): void
    {
        $this->request(['clinical_notes' => 'Fever'])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->get($this->url())->assertOk()->assertSee('Complete blood count')->assertSee('Chest X-ray')->assertSee('No charge set');
        $this->actingAs($this->drUser)->get($this->url('/create'))->assertOk()->assertSee('Complete blood count');
        $this->actingAs($this->tech)->get('/investigations')->assertOk()->assertSee('Asha Verma')->assertSee('Complete blood count');
        $this->actingAs($this->tech)->get('/investigations?status=resulted')->assertOk()->assertDontSee('Asha Verma');
        $this->actingAs($this->admin)->get("/patients/{$this->patient->id}")->assertOk()->assertSee('Investigations:');
        $this->actingAs($this->rita)->get($this->url())->assertOk()->assertDontSee('Enter result');
    }

    public function test_another_clinic_never_sees_these_investigations(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $item = $this->item();
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);

        $this->actingAs($adminB)->get('/investigations')->assertOk()->assertDontSee('Asha Verma');
        $this->actingAs($adminB)->get('/investigations/catalogue')->assertOk()->assertDontSee('Complete blood count');
        $this->actingAs($adminB)->get($this->url())->assertNotFound();
        $this->actingAs($adminB)->post($this->url("/items/{$item->id}/result"), ['result_summary' => 'hacked'])->assertNotFound();
        $this->actingAs($adminB)->put("/investigations/catalogue/{$this->cbc->id}", ['name' => 'Hacked', 'category' => 'laboratory'])->assertNotFound();
        $this->assertNull($item->fresh()->result_summary);
        // the same test name in the other clinic is its own entry
        $this->actingAs($adminB)->post('/investigations/catalogue', ['name' => 'Complete blood count', 'category' => 'laboratory'])->assertSessionHasNoErrors();
        $this->assertSame(2, Investigation::withoutGlobalScopes()->where('name', 'Complete blood count')->count());
    }

    public function test_a_clinic_that_never_uses_investigations_is_not_affected(): void
    {
        // no catalogue, no requests: every other screen still works for every role
        Investigation::query()->delete();
        $this->actingAs($this->drUser)->get("/patients/{$this->patient->id}/records")->assertOk();
        $this->actingAs($this->rita)->get("/patients/{$this->patient->id}")->assertOk();
        $this->actingAs($this->drUser)->get($this->url())->assertOk()->assertSee('No investigations have been requested');
    }
}
