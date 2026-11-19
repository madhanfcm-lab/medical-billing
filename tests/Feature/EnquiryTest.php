<?php

namespace Tests\Feature;

use App\Enums\EnquiryStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Services\EnquiryService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** The Enquiries menu: where phone, WhatsApp and walk-in enquiries are followed up and turned into appointments. */
class EnquiryTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private const COLS = ['received', 'who', 'interest', 'branch', 'source', 'status', 'actions'];

    private User $admin;

    private User $rita;

    private User $doctorUser;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->branch = Branch::main();
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->doctorUser = User::factory()->create()->assignRole('doctor');
    }

    private function make(array $over = []): Enquiry
    {
        return app(EnquiryService::class)->capture(array_merge(['name' => 'Anbu Selvan', 'phone' => '9876543210', 'treatment' => 'Braces', 'message' => 'For my daughter'], $over), $this->branch, $over['source'] ?? 'walk_in', '1.2.3.4');
    }

    private function tabCount(string $tab, array $extra = []): int
    {
        return $this->dt('/enquiries?tab='.$tab, self::COLS, '', ['tab' => $tab] + $extra, ['received', 'branch', 'source', 'status', 'actions', 'interest'])->json('recordsTotal');
    }

    // ═══ who sees them ═══

    public function test_reception_and_admin_see_enquiries_doctors_do_not(): void
    {
        $e = $this->make();

        $this->actingAs($this->rita)->get('/enquiries')->assertOk()->assertSee('Enquiries');
        $this->actingAs($this->admin)->get("/enquiries/{$e->id}")->assertOk()->assertSee('Anbu Selvan')->assertSee('For my daughter');
        $this->actingAs($this->doctorUser)->get('/enquiries')->assertForbidden();
        $this->actingAs($this->doctorUser)->get("/enquiries/{$e->id}")->assertForbidden();
        auth()->logout();
        $this->get('/enquiries')->assertRedirect('/login');
    }

    public function test_the_menu_shows_enquiries_with_a_count_of_new_ones(): void
    {
        $this->actingAs($this->rita)->get('/dashboard')->assertSee('Enquiries')->assertDontSee('nav-badge', false);

        $this->make();
        $this->make(['name' => 'Second Person', 'phone' => '9811100002']);
        $this->get('/dashboard')->assertSee('nav-badge', false)->assertSee('>2<', false);

        $this->actingAs($this->doctorUser)->get('/dashboard')->assertDontSee('Enquiries');
    }

    // ═══ the list ═══

    public function test_the_tabs_list_enquiries_by_status(): void
    {
        $new = $this->make();
        $contacted = $this->make(['name' => 'Contacted One', 'phone' => '9811100002']);
        $closed = $this->make(['name' => 'Closed One', 'phone' => '9811100003']);
        $this->actingAs($this->rita);
        app(EnquiryService::class)->contacted($contacted, 'Rang');
        app(EnquiryService::class)->close($closed, 'Not interested');

        $this->assertSame(1, $this->tabCount('new'));
        $this->assertSame(1, $this->tabCount('contacted'));
        $this->assertSame(0, $this->tabCount('booked'));
        $this->assertSame(1, $this->tabCount('closed'));
        $this->assertSame(3, $this->tabCount('all'));
        $this->assertNotNull($new);
    }

    public function test_search_and_filters_work(): void
    {
        $this->make();
        $this->make(['name' => 'Kavitha Raman', 'phone' => '9811100002', 'source' => 'phone']);
        $this->actingAs($this->rita);

        $this->assertSame(1, $this->dt('/enquiries?tab=all', self::COLS, 'Kavitha', ['tab' => 'all'], ['received', 'branch', 'source', 'status', 'actions', 'interest'])->json('recordsFiltered'));
        $this->assertSame(1, $this->dt('/enquiries?tab=all', self::COLS, '9876543210', ['tab' => 'all'], ['received', 'branch', 'source', 'status', 'actions', 'interest'])->json('recordsFiltered'));
        $this->assertSame(1, $this->dt('/enquiries?tab=all', self::COLS, 'Braces', ['tab' => 'all'], ['received', 'branch', 'source', 'status', 'actions'])->json('recordsFiltered') - 1);
        $this->assertSame(1, $this->tabCount('all', ['source' => 'phone']));
        $this->assertSame(0, $this->tabCount('all', ['from' => today()->addDay()->toDateString()]));
    }

    // ═══ logging one by hand ═══

    public function test_the_front_desk_logs_a_phone_enquiry(): void
    {
        $this->actingAs($this->rita)->get('/enquiries/create')->assertOk()->assertSee('Log an enquiry');

        $response = $this->post('/enquiries', ['name' => 'Phone Caller', 'phone' => '+91 98765 43211', 'source' => 'phone', 'treatment' => 'Implant', 'message' => 'Asked about price']);
        $e = Enquiry::where('name', 'Phone Caller')->firstOrFail();
        $response->assertRedirect(route('enquiries.show', $e));
        $this->assertSame('9876543211', $e->phone);
        $this->assertSame('phone', $e->source);
        $this->assertSame($this->branch->id, $e->branch_id);
        $this->assertSame(EnquiryStatus::New, $e->status);
    }

    public function test_logging_an_enquiry_is_checked(): void
    {
        $this->actingAs($this->rita);
        $this->post('/enquiries', ['name' => '', 'phone' => '123', 'source' => 'phone'])->assertSessionHasErrors(['name', 'phone']);
        $this->post('/enquiries', ['name' => 'Ok Name', 'phone' => '9876543210', 'source' => 'website'])->assertSessionHasErrors('source');   // the old website source is no longer offered
        $this->post('/enquiries', ['name' => 'Ok Name', 'phone' => '9876543210', 'source' => 'phone', 'preferred_date' => today()->subDay()->toDateString()])->assertSessionHasErrors('preferred_date');
        $this->assertSame(0, Enquiry::count());
    }

    // ═══ working an enquiry ═══

    public function test_marking_contacted_closing_and_reopening(): void
    {
        $e = $this->make();
        $this->actingAs($this->rita);

        $this->post("/enquiries/{$e->id}/contacted", ['note' => 'Rang, will come Saturday'])->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame(EnquiryStatus::Contacted, $e->status);
        $this->assertSame($this->rita->id, $e->contacted_by);
        $this->assertNotNull($e->contacted_at);
        $this->assertStringContainsString('Rita: Rang, will come Saturday', $e->notes);

        $this->post("/enquiries/{$e->id}/close", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/enquiries/{$e->id}/close", ['reason' => 'Went elsewhere'])->assertSessionHasNoErrors();
        $this->assertSame(EnquiryStatus::Closed, $e->fresh()->status);
        $this->assertSame('Went elsewhere', $e->fresh()->closed_reason);

        $this->post("/enquiries/{$e->id}/contacted", [])->assertSessionHasErrors('status');          // already closed
        $this->post("/enquiries/{$e->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(EnquiryStatus::New, $e->fresh()->status);
        $this->assertNull($e->fresh()->closed_reason);
        $this->post("/enquiries/{$e->id}/reopen")->assertSessionHasErrors('status');                  // only a closed one can be re-opened
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'enquiry', 'subject_id' => $e->id, 'event' => 'contacted']);
    }

    public function test_notes_accumulate(): void
    {
        $e = $this->make();
        $this->actingAs($this->admin)->post("/enquiries/{$e->id}/note", ['note' => 'First call: no answer'])->assertSessionHasNoErrors();
        $this->post("/enquiries/{$e->id}/note", ['note' => 'Second call: spoke to father'])->assertSessionHasNoErrors();
        $this->post("/enquiries/{$e->id}/note", ['note' => ''])->assertSessionHasErrors('note');

        $this->assertStringContainsString('First call: no answer', $e->fresh()->notes);
        $this->assertStringContainsString('Second call: spoke to father', $e->fresh()->notes);
        $this->actingAs($this->admin)->get("/enquiries/{$e->id}")->assertSee('First call: no answer')->assertSee('Second call: spoke to father');
    }

    // ═══ turning it into an appointment ═══

    public function test_book_creates_the_patient_and_opens_the_appointment_form_filled_in(): void
    {
        $e = $this->make(['preferred_date' => today()->addDays(2)->toDateString(), 'time_slot' => 'Evening (05:00 PM - 09:00 PM)']);

        $this->actingAs($this->rita)->post("/enquiries/{$e->id}/book")->assertRedirect();
        $patient = Patient::firstOrFail();
        $this->assertSame('Anbu Selvan', $patient->name);
        $this->assertSame('9876543210', $patient->phone);
        $this->assertSame($patient->id, $e->fresh()->patient_id);

        $page = $this->get(route('appointments.create', ['patient' => $patient->id, 'enquiry' => $e->id]))->assertOk();
        $page->assertSee('Booking from an enquiry by')->assertSee('Anbu Selvan')->assertSee('name="enquiry_id"', false)->assertSee('Braces — For my daughter')->assertSee(today()->addDays(2)->toDateString())->assertSee('17:30');
    }

    public function test_booking_again_reuses_the_patient_and_a_family_stays_separate(): void
    {
        $existing = Patient::factory()->create(['name' => 'Anbu Selvan', 'phone' => '9876543210', 'branch_id' => $this->branch->id]);
        $same = $this->make();
        $family = $this->make(['name' => 'Kavitha Anbu']);
        $this->actingAs($this->rita);

        $this->post("/enquiries/{$same->id}/book");
        $this->post("/enquiries/{$family->id}/book");
        $this->post("/enquiries/{$same->id}/book");   // clicking again changes nothing

        $this->assertSame(2, Patient::where('phone', '9876543210')->count());
        $this->assertSame($existing->id, $same->fresh()->patient_id);
        $this->assertNotSame($existing->id, $family->fresh()->patient_id);
    }

    public function test_saving_the_appointment_marks_the_enquiry_booked(): void
    {
        $doctor = Doctor::factory()->create();
        $e = $this->make();
        $this->actingAs($this->rita)->post("/enquiries/{$e->id}/book");
        $patient = Patient::firstOrFail();

        $this->post('/appointments', [
            'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'appointment_date' => today()->addDay()->toDateString(), 'appointment_time' => '10:30', 'duration_minutes' => 15,
            'reason' => 'Braces', 'enquiry_id' => $e->id,
        ])->assertSessionHasNoErrors();

        $appointment = Appointment::firstOrFail();
        $e->refresh();
        $this->assertSame(EnquiryStatus::Booked, $e->status);
        $this->assertSame($appointment->id, $e->appointment_id);
        $this->get("/enquiries/{$e->id}")->assertSee($appointment->booking_number)->assertDontSee(route('enquiries.book', $e));
        $this->assertSame(1, $this->tabCount('booked'));
        $this->assertSame(0, $this->tabCount('new'));
    }

    public function test_a_closed_or_booked_enquiry_cannot_be_booked_through_the_form(): void
    {
        $e = $this->make();
        $this->actingAs($this->rita);
        app(EnquiryService::class)->close($e, 'Not interested');

        $page = $this->get(route('appointments.create', ['enquiry' => $e->id]))->assertOk();
        $page->assertDontSee('Booking from an enquiry by');   // not open: the form is a plain one
    }

    // ═══ separation ═══

    public function test_a_row_with_the_retired_website_source_still_shows_without_error(): void
    {
        $legacy = Enquiry::create(['name' => 'Old Row', 'phone' => '9811100555', 'source' => 'website', 'status' => 'new', 'branch_id' => $this->branch->id]);
        $this->assertSame('Website', $legacy->source_label);
        $this->assertArrayNotHasKey('website', Enquiry::SOURCES);

        $this->actingAs($this->admin);
        $this->get('/enquiries')->assertOk();
        $this->get("/enquiries/{$legacy->id}")->assertOk()->assertSee('Website');
        $this->assertSame(1, $this->tabCount('all', ['source' => 'website']));
        $this->get('/enquiries/create')->assertOk()->assertDontSee('value="website"', false);
    }

    public function test_the_enquiry_inbox_is_shared_by_every_branch_of_the_clinic(): void
    {
        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'is_active' => true]);
        $e = $this->make();
        $northEnquiry = app(EnquiryService::class)->capture(['name' => 'North Person', 'phone' => '9811100077'], $north, 'phone');

        // Working in one branch, the front desk still sees an enquiry that chose another one (it shows which branch).
        $this->admin->branches()->syncWithoutDetaching([$north->id]);
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => $north->id]);
        $this->assertSame(2, $this->tabCount('all'));
        $this->get("/enquiries/{$northEnquiry->id}")->assertOk();
        $this->get("/enquiries/{$e->id}")->assertOk();
        $this->assertSame(1, $this->tabCount('all', ['branch' => $this->branch->id]));   // and can be narrowed to one branch
        $this->assertSame(2, $this->tabCount('new'));

        // …and it can be turned into an appointment from the branch the staff member is in, even though it chose another branch.
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create(['branch_id' => $north->id]);
        $this->post('/appointments', ['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'appointment_date' => today()->addDays(2)->toDateString(), 'appointment_time' => '11:00', 'duration_minutes' => 15, 'enquiry_id' => $e->id])->assertSessionHasNoErrors();
        $this->assertSame('booked', $e->fresh()->status->value);
    }

    public function test_another_clinic_never_sees_these_enquiries(): void
    {
        $e = $this->make();
        $other = Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]);
        $betaBranch = new Branch(['name' => 'Beta Main', 'code' => 'BM', 'is_active' => true]);
        $betaBranch->organization_id = $other->id;
        $betaBranch->save();
        $betaAdmin = User::factory()->create(['organization_id' => $other->id])->assignRole('admin');
        $betaAdmin->branches()->attach($betaBranch->id);

        $this->actingAs($betaAdmin)->get("/enquiries/{$e->id}")->assertNotFound();
        $this->post("/enquiries/{$e->id}/close", ['reason' => 'x'])->assertNotFound();
        $this->post("/enquiries/{$e->id}/book")->assertNotFound();
        $this->assertSame(0, $this->tabCount('all'));
        $this->assertSame(EnquiryStatus::New, $e->fresh()->status);
        $this->assertNotNull(app(CurrentBranch::class));
    }

    public function test_only_staff_who_manage_enquiries_can_change_them(): void
    {
        $e = $this->make();
        $viewer = User::factory()->create()->assignRole('doctor');
        $viewer->givePermissionTo('enquiries.view');

        $this->actingAs($viewer)->get('/enquiries')->assertOk();
        $this->post("/enquiries/{$e->id}/close", ['reason' => 'x'])->assertForbidden();
        $this->post("/enquiries/{$e->id}/book")->assertForbidden();
        $this->get('/enquiries/create')->assertForbidden();
    }
}
