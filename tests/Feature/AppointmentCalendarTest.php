<?php

namespace Tests\Feature;

use App\Enums\AppointmentAction;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ConfirmationMode;
use App\Events\AppointmentActivity;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Services\AppointmentService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The calendar page and its feeds, dragging to reschedule, completing, events, and who may see or do what. */
class AppointmentCalendarTest extends TestCase
{
    use RefreshDatabase;

    private const MONDAY = '2026-11-16';

    private const WINDOW = ['start' => '2026-11-16T00:00:00Z', 'end' => '2026-11-23T00:00:00Z'];

    private User $admin;

    private User $rita;

    private User $doctorUser;

    private User $otherDoctorUser;

    private Patient $patient;

    private Doctor $rao;

    private Doctor $iyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::MONDAY.' 08:00:00'));   // a Monday, so weekdays in the tests are known
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');
        $this->doctorUser = User::factory()->create()->assignRole('doctor');
        $this->otherDoctorUser = User::factory()->create()->assignRole('doctor');
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210']);
        $this->rao = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->doctorUser->id]);
        $this->iyer = Doctor::factory()->create(['name' => 'Dr. Iyer', 'user_id' => $this->otherDoctorUser->id]);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id,
            'appointment_date' => '2026-11-17', 'appointment_time' => '10:30', 'duration_minutes' => 15, 'reason' => 'Check-up',
        ], $over);
    }

    private function book(array $over = []): Appointment
    {
        return app(AppointmentService::class)->book($this->payload($over));
    }

    private function feed(User $as, array $query = [])
    {
        return $this->actingAs($as)->getJson('/appointments/calendar/events?'.http_build_query(array_merge(self::WINDOW, $query)));
    }

    // ═══ the page ═══

    public function test_sanity_the_test_dates_fall_on_a_monday(): void
    {
        $this->assertSame(1, Carbon::parse(self::MONDAY)->dayOfWeekIso);
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
    }

    public function test_the_calendar_page_opens_for_everyone_who_can_see_appointments_and_not_for_guests(): void
    {
        foreach ([$this->admin, $this->rita, $this->doctorUser] as $user) {
            $this->actingAs($user)->get('/appointments/calendar')->assertOk()->assertSee('id="calendar"', false)->assertSee('fullcalendar@6.1.15', false);
        }
        auth()->logout();
        $this->get('/appointments/calendar')->assertRedirect('/login');
    }

    public function test_the_page_offers_the_filters_and_the_list_and_calendar_link_each_other(): void
    {
        $this->actingAs($this->rita)->get('/appointments/calendar')
            ->assertSee('id="f_doctor"', false)->assertSee('id="f_status"', false)->assertSee('id="f_type"', false)
            ->assertSee('Dr. Rao')->assertSee('Awaiting confirmation')->assertSee('Check-up')->assertSee('List view');
        $this->actingAs($this->rita)->get('/appointments')->assertSee('Calendar');
        $this->actingAs($this->rita)->get('/dashboard')->assertSee('appointments/calendar', false);   // the menu item
    }

    public function test_a_doctor_sees_no_doctor_filter_and_cannot_book_from_the_calendar(): void
    {
        $this->actingAs($this->doctorUser)->get('/appointments/calendar')->assertOk()->assertDontSee('id="f_doctor"', false)->assertDontSee('data-book-appt', false);
    }

    public function test_the_booking_pop_up_can_register_a_new_patient_and_picks_a_type(): void
    {
        $this->actingAs($this->rita)->get('/appointments/calendar')->assertSee('new_patient[name]', false)->assertSee('name="appointment_type"', false);
    }

    public function test_booking_requests_waiting_appear_beside_the_calendar(): void
    {
        $this->actingAs($this->rita)->get('/appointments/calendar')->assertSee('Booking requests')->assertSee('No requests waiting');

        Enquiry::create(['name' => 'Meena Iyer', 'phone' => '9811100777', 'treatment' => 'Braces', 'source' => 'phone', 'status' => 'new', 'branch_id' => Branch::main()->id]);
        $this->actingAs($this->rita)->get('/appointments/calendar')->assertSee('Meena Iyer')->assertSee('Braces')->assertSee('data-book-enquiry', false);
        // the doctor has no enquiries permission, so no such panel
        $this->actingAs($this->doctorUser)->get('/appointments/calendar')->assertDontSee('Booking requests');
    }

    // ═══ the events feed ═══

    public function test_the_feed_returns_real_appointments_in_the_clinics_own_time_with_no_offset(): void
    {
        $a = $this->book(['appointment_time' => '23:30', 'duration_minutes' => 20, 'appointment_type' => 'treatment']);

        $json = $this->feed($this->rita)->assertOk()->json();
        $this->assertCount(1, $json);
        $e = $json[0];
        $this->assertSame($a->id, $e['id']);
        $this->assertSame('Asha Verma', $e['title']);
        $this->assertSame('2026-11-17T23:30:00', $e['start']);       // exactly what is stored: no "Z", no "+05:30"
        $this->assertSame('2026-11-17T23:50:00', $e['end']);
        $this->assertSame(AppointmentStatus::Scheduled->color(), $e['backgroundColor']);
        $this->assertSame('Dr. Rao', $e['extendedProps']['doctor']);
        $this->assertSame('9876543210', $e['extendedProps']['phone']);
        $this->assertSame('Treatment', $e['extendedProps']['type']);
        $this->assertSame(route('appointments.show', $a), $e['extendedProps']['url']);
        $this->assertTrue($e['editable']);
    }

    public function test_the_window_includes_its_first_and_last_day_and_excludes_the_day_after(): void
    {
        $first = $this->book(['appointment_date' => '2026-11-16', 'appointment_time' => '08:30']);
        $last = $this->book(['appointment_date' => '2026-11-22', 'appointment_time' => '23:40']);
        $this->book(['appointment_date' => '2026-11-23', 'appointment_time' => '09:00']);   // the calendar's end is exclusive

        $ids = collect($this->feed($this->rita)->assertOk()->json())->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$first->id, $last->id], $ids);
    }

    public function test_the_feed_filters_by_doctor_status_and_type(): void
    {
        $a = $this->book(['appointment_time' => '09:00', 'appointment_type' => 'consultation']);
        $b = $this->book(['appointment_time' => '09:00', 'doctor_id' => $this->iyer->id, 'appointment_type' => 'emergency']);
        app(AppointmentService::class)->cancel($b, 'Patient called');

        $ids = fn (array $q) => collect($this->feed($this->rita, $q)->assertOk()->json())->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids([]));
        $this->assertSame([$a->id], $ids(['doctor_id' => $this->rao->id]));
        $this->assertSame([$b->id], $ids(['status' => 'cancelled']));
        $this->assertSame([$a->id], $ids(['type' => 'consultation']));
        $this->assertSame([], $ids(['type' => 'checkup']));
    }

    public function test_the_feed_rejects_bad_input(): void
    {
        $this->actingAs($this->rita)->getJson('/appointments/calendar/events')->assertStatus(422)->assertJsonValidationErrors(['start', 'end']);
        $this->feed($this->rita, ['status' => 'nonsense'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->feed($this->rita, ['type' => 'nonsense'])->assertStatus(422)->assertJsonValidationErrors('type');
        $this->feed($this->rita, ['doctor_id' => 999999])->assertStatus(422)->assertJsonValidationErrors('doctor_id');
    }

    public function test_a_doctor_only_gets_their_own_appointments(): void
    {
        $mine = $this->book(['appointment_time' => '09:00']);
        $this->book(['appointment_time' => '09:00', 'doctor_id' => $this->iyer->id]);

        $ids = collect($this->feed($this->doctorUser)->assertOk()->json())->pluck('id')->all();
        $this->assertSame([$mine->id], $ids);
        // and asking for the other doctor's diary still returns nothing of theirs
        $this->assertSame([], $this->feed($this->doctorUser, ['doctor_id' => $this->iyer->id])->assertOk()->json());
        // a doctor can look but not move: nothing is draggable
        $this->assertFalse($this->feed($this->doctorUser)->json('0.editable'));
    }

    public function test_only_open_appointments_can_be_dragged(): void
    {
        $open = $this->book(['appointment_time' => '09:00']);
        $done = $this->book(['appointment_time' => '11:00']);
        app(AppointmentService::class)->cancel($done, 'x');

        $by = collect($this->feed($this->rita)->json())->keyBy('id');
        $this->assertTrue($by[$open->id]['editable']);
        $this->assertFalse($by[$done->id]['editable']);
        $this->assertContains('is-closed', $by[$done->id]['classNames']);
    }

    // ═══ isolation ═══

    public function test_the_calendar_only_shows_the_branch_being_worked_in_and_all_branches_on_request(): void
    {
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->admin->branches()->syncWithoutDetaching([$north->id]);

        $mainAppt = $this->book(['appointment_time' => '09:00']);
        $current = app(CurrentBranch::class);
        $current->set($north, $north);
        $northPatient = Patient::factory()->create();
        $northAppt = app(AppointmentService::class)->book($this->payload(['appointment_time' => '12:00', 'patient_id' => $northPatient->id]));
        $current->clear();

        $ids = fn () => collect($this->feed($this->admin)->assertOk()->json())->pluck('id')->all();

        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => $north->id]);
        $this->assertSame([$northAppt->id], $ids());

        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => Branch::main()->id]);
        $this->assertSame([$mainAppt->id], $ids());

        // every branch at once, then one chosen from the filter
        $this->actingAs($this->admin)->post('/branch/switch', ['branch' => 'all']);
        $this->assertEqualsCanonicalizing([$mainAppt->id, $northAppt->id], $ids());
        $this->assertSame([$northAppt->id], collect($this->feed($this->admin, ['branch_id' => $north->id])->json())->pluck('id')->all());
    }

    public function test_a_branch_the_person_may_not_use_cannot_be_asked_for(): void
    {
        $north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);   // Rita is only in the main branch

        $this->feed($this->rita, ['branch_id' => $north->id])->assertStatus(422)->assertJsonValidationErrors('branch_id');
        // and she gets no branch choice on the page
        $this->actingAs($this->rita)->get('/appointments/calendar')->assertDontSee('id="f_branch"', false);
    }

    public function test_another_clinics_appointments_never_appear(): void
    {
        $this->book(['appointment_time' => '09:00']);

        $other = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 1, 'is_active' => true]);
        $betaBranch = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $betaBranch->organization_id = $other->id;
        $betaBranch->save();
        $betaAdmin = User::factory()->create(['organization_id' => $other->id])->assignRole('admin');
        $betaAdmin->branches()->attach($betaBranch->id);

        $current = app(CurrentBranch::class);
        $current->set($betaBranch, $betaBranch);
        $betaDoctor = Doctor::factory()->create(['name' => 'Dr. Beta']);
        $betaPatient = Patient::factory()->create(['name' => 'Beta Patient']);
        $betaAppt = app(AppointmentService::class)->book($this->payload(['patient_id' => $betaPatient->id, 'doctor_id' => $betaDoctor->id, 'appointment_time' => '09:00']));
        $current->clear();

        $this->assertSame([$betaAppt->id], collect($this->feed($betaAdmin)->assertOk()->json())->pluck('id')->all());
        $mine = collect($this->feed($this->admin)->assertOk()->json());
        $this->assertCount(1, $mine);
        $this->assertNotContains($betaAppt->id, $mine->pluck('id')->all());
        // asking for the other clinic's doctor is refused outright
        $this->feed($this->admin, ['doctor_id' => $betaDoctor->id])->assertStatus(422);
        // and moving the other clinic's appointment is simply not found
        $this->actingAs($this->admin)->postJson("/appointments/{$betaAppt->id}/reschedule", ['appointment_date' => '2026-11-18', 'appointment_time' => '10:00'])->assertNotFound();
        $this->actingAs($this->admin)->postJson("/appointments/{$betaAppt->id}/complete")->assertNotFound();
    }

    // ═══ rescheduling ═══

    public function test_dragging_moves_the_appointment_and_reports_it(): void
    {
        $a = $this->book();

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-18', 'appointment_time' => '14:45'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonFragment(['message' => 'Moved to Wed 18-11-2026 at 02:45 PM.']);

        $a->refresh();
        $this->assertSame('2026-11-18', $a->appointment_date->toDateString());
        $this->assertSame('14:45', substr($a->appointment_time, 0, 5));
        $this->assertSame(15, $a->duration_minutes);            // the length is kept
        $this->assertSame('Check-up', $a->reason);
        $this->assertSame($this->rao->id, $a->doctor_id);
    }

    public function test_moving_a_confirmed_appointment_asks_for_confirmation_again(): void
    {
        $a = $this->book();
        app(AppointmentService::class)->confirm($a, ConfirmationMode::Phone);

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-18', 'appointment_time' => '10:30'])
            ->assertOk()->assertJsonFragment(['message' => 'Moved to Wed 18-11-2026 at 10:30 AM. It needs to be confirmed with the patient again.']);
        $this->assertSame(AppointmentStatus::Scheduled, $a->fresh()->status);
        $this->assertNull($a->fresh()->confirmed_at);
    }

    public function test_a_reschedule_can_also_change_the_doctor(): void
    {
        $a = $this->book();

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-17', 'appointment_time' => '10:30', 'doctor_id' => $this->iyer->id])->assertOk();
        $this->assertSame($this->iyer->id, $a->fresh()->doctor_id);
    }

    public function test_a_reschedule_into_the_past_or_off_the_clock_is_refused(): void
    {
        $a = $this->book();

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-15', 'appointment_time' => '10:00'])
            ->assertStatus(422)->assertJsonValidationErrors('appointment_date');
        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-16', 'appointment_time' => '07:00'])   // today, earlier than "now" (08:00)
            ->assertStatus(422)->assertJsonValidationErrors('appointment_time');
        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-17'])
            ->assertStatus(422)->assertJsonValidationErrors('appointment_time');
        $this->assertSame('10:30', substr($a->fresh()->appointment_time, 0, 5));
    }

    public function test_a_reschedule_cannot_double_book_the_doctor_unless_the_desk_says_so(): void
    {
        $a = $this->book(['appointment_time' => '09:00']);
        $this->book(['appointment_time' => '11:00', 'patient_id' => Patient::factory()->create()->id]);

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-17', 'appointment_time' => '11:00'])
            ->assertStatus(422)->assertJsonValidationErrors('appointment_time');
        $this->assertSame('09:00', substr($a->fresh()->appointment_time, 0, 5));

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-17', 'appointment_time' => '11:00', 'allow_overlap' => true])->assertOk();
        $this->assertSame('11:00', substr($a->fresh()->appointment_time, 0, 5));
    }

    public function test_moving_within_its_own_slot_is_not_a_clash_with_itself(): void
    {
        $a = $this->book(['appointment_time' => '10:00', 'duration_minutes' => 30]);

        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-17', 'appointment_time' => '10:15'])->assertOk();
    }

    public function test_only_people_who_manage_appointments_may_reschedule_and_only_open_ones(): void
    {
        $a = $this->book();
        $body = ['appointment_date' => '2026-11-18', 'appointment_time' => '10:30'];

        $this->actingAs($this->doctorUser)->postJson("/appointments/{$a->id}/reschedule", $body)->assertForbidden();
        $this->assertSame('2026-11-17', $a->fresh()->appointment_date->toDateString());

        app(AppointmentService::class)->cancel($a, 'x');
        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", $body)->assertForbidden();
    }

    public function test_a_service_level_reschedule_of_a_closed_appointment_is_refused(): void
    {
        $a = $this->book();
        app(AppointmentService::class)->cancel($a, 'x');

        $this->expectException(ValidationException::class);
        app(AppointmentService::class)->reschedule($a->fresh(), ['appointment_date' => '2026-11-18', 'appointment_time' => '10:00']);
    }

    // ═══ completing ═══

    private function arrived(array $over = []): Appointment
    {
        $a = $this->book(array_merge(['appointment_date' => self::MONDAY, 'appointment_time' => '10:00'], $over));
        app(AppointmentService::class)->checkIn($a);

        return $a->fresh();
    }

    public function test_the_front_desk_cannot_complete_an_arrived_appointment(): void
    {
        $a = $this->arrived();
        $this->assertSame(AppointmentStatus::CheckedIn, $a->status);

        // Completion is the doctor's finalized consultation. The desk has no way to close a visit that was never seen.
        $this->assertFalse($this->rita->can('complete', $a));
        $this->actingAs($this->rita)->post("/appointments/{$a->id}/complete", ['reason' => 'Patient left early'])->assertForbidden();
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);
    }

    public function test_a_doctor_closes_only_their_own_appointment_and_must_give_a_reason(): void
    {
        $a = $this->arrived();
        $this->assertTrue($this->doctorUser->can('complete', $a));
        $this->assertFalse($this->otherDoctorUser->can('complete', $a));

        $this->actingAs($this->otherDoctorUser)->post("/appointments/{$a->id}/complete", ['reason' => 'Procedure only'])->assertForbidden();
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);

        $this->actingAs($this->doctorUser)->post("/appointments/{$a->id}/complete")->assertSessionHasErrors('reason');
        $this->actingAs($this->doctorUser)->post("/appointments/{$a->id}/complete", ['reason' => 'abc'])->assertSessionHasErrors('reason');
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);

        $this->actingAs($this->doctorUser)->post("/appointments/{$a->id}/complete", ['reason' => 'Procedure only, recorded in the dental chart'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(AppointmentStatus::Completed, $a->fresh()->status);

        // audited with the reason and who did it
        $log = \App\Models\ActivityLog::where('event', 'completed without consultation')->firstOrFail();
        $this->assertSame($a->id, $log->subject_id);
        $this->assertSame($this->doctorUser->id, $log->user_id);
        $this->assertSame('Procedure only, recorded in the dental chart', $log->new_values['reason']);
        $this->assertSame('checked_in', $log->old_values['status']);
    }

    public function test_a_clinic_admin_may_close_an_arrived_appointment_with_a_reason(): void
    {
        $a = $this->arrived();
        $this->assertTrue($this->admin->can('complete', $a));
        $this->actingAs($this->admin)->post("/appointments/{$a->id}/complete", ['reason' => 'Doctor left, visit abandoned'])->assertRedirect();
        $this->assertSame(AppointmentStatus::Completed, $a->fresh()->status);
        $this->assertTrue(\App\Models\ActivityLog::where('event', 'completed without consultation')->where('user_id', $this->admin->id)->exists());
    }

    public function test_only_an_appointment_where_the_patient_has_arrived_can_be_closed(): void
    {
        $waiting = $this->book(['appointment_time' => '09:00']);
        $this->assertFalse($this->admin->can('complete', $waiting));
        $this->actingAs($this->admin)->post("/appointments/{$waiting->id}/complete", ['reason' => 'Not arrived yet'])->assertForbidden();

        $a = $this->arrived(['appointment_time' => '11:00']);
        $this->actingAs($this->admin)->post("/appointments/{$a->id}/complete", ['reason' => 'Closed by the administrator']);
        // and once is enough
        $this->actingAs($this->admin)->post("/appointments/{$a->id}/complete", ['reason' => 'Closed by the administrator'])->assertForbidden();
        $this->expectException(ValidationException::class);
        app(AppointmentService::class)->complete($a->fresh());
    }

    public function test_a_visit_with_a_consultation_cannot_be_closed_without_finalizing_it(): void
    {
        $a = $this->arrived();
        // a consultation exists for the visit (even a draft): it must be finalized, not skipped
        $c = (new \App\Models\VisitConsultation)->belongToVisit(\App\Models\Visit::findOrFail($a->visit_id));
        $c->forceFill(['specialty' => 'general_medicine', 'template_key' => 'general_medicine', 'template_version' => 1, 'data' => ['complaint' => 'x'], 'status' => 'draft'])->saveQuietly();

        $this->actingAs($this->doctorUser)->post("/appointments/{$a->id}/complete", ['reason' => 'Skipping the consultation'])->assertSessionHasErrors('status');
        $this->assertSame(AppointmentStatus::CheckedIn, $a->fresh()->status);
        $this->assertFalse(\App\Models\ActivityLog::where('event', 'completed without consultation')->exists());
    }

    public function test_a_completed_appointment_is_closed_for_everything_else(): void
    {
        $a = $this->arrived();
        app(AppointmentService::class)->complete($a);

        $this->assertFalse($this->admin->can('manage', $a->fresh()));
        $this->assertFalse($a->fresh()->status->isOpen());
        $this->actingAs($this->admin)->post("/appointments/{$a->id}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->get("/appointments/{$a->id}")->assertOk()->assertSee('Completed');
    }

    public function test_completed_appointments_still_count_on_the_days_list(): void
    {
        $a = $this->arrived();
        $before = $this->actingAs($this->admin)->get('/dashboard')->viewData('cards')['today_appointments'];
        app(AppointmentService::class)->complete($a);
        $after = $this->actingAs($this->admin)->get('/dashboard')->viewData('cards')['today_appointments'];

        $this->assertSame($before, $after);
        $this->assertSame(1, $after);
    }

    // ═══ events for later notifications ═══

    public function test_every_step_of_an_appointments_life_announces_itself_after_it_is_saved(): void
    {
        Event::fake([AppointmentActivity::class]);
        $svc = app(AppointmentService::class);

        $a = $this->book(['appointment_date' => self::MONDAY, 'appointment_time' => '10:00']);
        $svc->update($a, array_merge($this->payload(['appointment_date' => self::MONDAY, 'appointment_time' => '10:00']), ['reason' => 'New reason']));
        $svc->reschedule($a->fresh(), ['appointment_date' => self::MONDAY, 'appointment_time' => '12:00']);
        $svc->confirm($a->fresh(), ConfirmationMode::Phone);
        $svc->checkIn($a->fresh());
        $svc->complete($a->fresh());

        $b = $this->book(['appointment_time' => '09:00', 'patient_id' => Patient::factory()->create()->id]);
        $svc->cancel($b, 'x');

        $this->travelTo(Carbon::parse('2026-11-19 08:00'));
        $c = $svc->book($this->payload(['appointment_date' => '2026-11-19', 'appointment_time' => '15:00', 'patient_id' => Patient::factory()->create()->id]));
        $this->travelTo(Carbon::parse('2026-11-20 08:00'));
        $svc->markNoShow($c->fresh());

        $seen = collect(Event::dispatched(AppointmentActivity::class))->map(fn ($args) => $args[0]->action)->all();
        $this->assertSame([
            AppointmentAction::Booked, AppointmentAction::Updated, AppointmentAction::Rescheduled, AppointmentAction::Confirmed,
            AppointmentAction::CheckedIn, AppointmentAction::Completed, AppointmentAction::Booked, AppointmentAction::Cancelled,
            AppointmentAction::Booked, AppointmentAction::NoShow,
        ], $seen);
    }

    public function test_a_refused_booking_announces_nothing(): void
    {
        Event::fake([AppointmentActivity::class]);
        $this->book(['appointment_time' => '10:00']);

        try {
            $this->book(['appointment_time' => '10:00', 'patient_id' => Patient::factory()->create()->id]);
            $this->fail('the clash should have been refused');
        } catch (ValidationException) {
        }

        Event::assertDispatchedTimes(AppointmentActivity::class, 1);
    }

    // ═══ type, new patient, midnight ═══

    public function test_the_type_is_saved_and_must_be_a_known_one(): void
    {
        $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['appointment_type' => 'emergency']))->assertOk();
        $this->assertSame(AppointmentType::Emergency, Appointment::query()->latest('id')->first()->appointment_type);

        $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['appointment_type' => 'spa-day', 'appointment_time' => '12:00']))->assertStatus(422)->assertJsonValidationErrors('appointment_type');
        // optional
        $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['appointment_time' => '13:00']))->assertOk();
    }

    public function test_a_walk_in_can_be_registered_and_booked_in_one_step(): void
    {
        $before = Patient::count();

        $this->actingAs($this->rita)->postJson('/appointments', $this->payload([
            'patient_id' => null, 'new_patient' => ['name' => 'Ravi Kumar', 'phone' => '+91 98765 11111', 'gender' => 'male'],
        ]))->assertOk()->assertJsonPath('success', true);

        $this->assertSame($before + 1, Patient::count());
        $p = Patient::where('name', 'Ravi Kumar')->firstOrFail();
        $this->assertSame('9876511111', $p->phone);                 // "+91 98765 11111" is cleaned like on the patient form
        $this->assertNotEmpty($p->uhid);
        $this->assertSame(Branch::main()->id, $p->branch_id);
        $this->assertSame($p->id, Appointment::query()->latest('id')->first()->patient_id);
    }

    public function test_a_refused_booking_does_not_leave_a_half_registered_patient_behind(): void
    {
        $this->book(['appointment_time' => '10:00']);
        $before = Patient::count();

        $this->actingAs($this->rita)->postJson('/appointments', $this->payload([
            'patient_id' => null, 'appointment_time' => '10:00', 'new_patient' => ['name' => 'Ravi Kumar', 'phone' => '9876511111', 'gender' => 'male'],
        ]))->assertStatus(422)->assertJsonValidationErrors('appointment_time');

        $this->assertSame($before, Patient::count());
        $this->assertSame(1, Appointment::count());
    }

    public function test_new_patient_details_are_checked_and_twins_are_refused(): void
    {
        $post = fn (array $np) => $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['patient_id' => null, 'new_patient' => $np]));

        $post(['name' => '', 'phone' => '12345', 'gender' => 'robot'])->assertStatus(422)->assertJsonValidationErrors(['new_patient.name', 'new_patient.phone', 'new_patient.gender']);
        // same name and mobile as an existing patient: the same person registered twice
        $post(['name' => 'Asha Verma', 'phone' => '9876543210', 'gender' => 'female'])->assertStatus(422)->assertJsonValidationErrors('new_patient.phone');
        // no patient and no details at all
        $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['patient_id' => null]))->assertStatus(422)->assertJsonValidationErrors('patient_id');
    }

    public function test_an_appointment_cannot_run_past_midnight(): void
    {
        $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['appointment_time' => '23:30', 'duration_minutes' => 60]))
            ->assertStatus(422)->assertJsonValidationErrors('appointment_time');
        $this->actingAs($this->rita)->postJson('/appointments', $this->payload(['appointment_time' => '23:30', 'duration_minutes' => 20]))->assertOk();

        // moving one has the same rule: 23:55 + its 15 minutes would end after midnight
        $a = $this->book(['appointment_time' => '09:00']);
        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-18', 'appointment_time' => '23:55'])
            ->assertStatus(422)->assertJsonValidationErrors('appointment_time');
        $this->actingAs($this->rita)->postJson("/appointments/{$a->id}/reschedule", ['appointment_date' => '2026-11-18', 'appointment_time' => '23:40'])->assertOk();
    }
}
