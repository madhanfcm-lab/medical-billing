<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorTimeOff;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\DoctorAvailabilityService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** A doctor's working days, hours, breaks and leave: what they allow, what they refuse, and the screens that set them. */
class DoctorAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    // 2026-11-16 is a Monday
    private const MON = '2026-11-16';

    private const TUE = '2026-11-17';

    private const SAT = '2026-11-21';

    private const SUN = '2026-11-22';

    private User $admin;

    private User $rita;

    private User $doctorUser;

    private Patient $patient;

    private Doctor $rao;

    private Branch $main;

    private Branch $north;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-15 08:00:00'));   // the Sunday before
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->doctorUser = User::factory()->create()->assignRole('doctor');
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210']);
        $this->rao = Doctor::factory()->create(['name' => 'Dr. Rao', 'user_id' => $this->doctorUser->id]);
    }

    /** Mon-Fri 09:00-17:00 with a 13:00-14:00 break at the main branch. */
    private function weekdaysAtMain(?Doctor $doctor = null, int $slot = 15): void
    {
        foreach ([1, 2, 3, 4, 5] as $day) {
            DoctorSchedule::create(['doctor_id' => ($doctor ?? $this->rao)->id, 'branch_id' => $this->main->id, 'weekday' => $day, 'start_time' => '09:00', 'end_time' => '17:00', 'break_start' => '13:00', 'break_end' => '14:00', 'slot_minutes' => $slot]);
        }
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'patient_id' => $this->patient->id, 'doctor_id' => $this->rao->id,
            'appointment_date' => self::MON, 'appointment_time' => '10:00', 'duration_minutes' => 15,
        ], $over);
    }

    private function book(array $over = []): Appointment
    {
        return app(AppointmentService::class)->book($this->payload($over));
    }

    /** The message the booking is refused with, or null if it went through. */
    private function refusal(array $over = []): ?string
    {
        try {
            $this->book($over);
        } catch (ValidationException $e) {
            return $e->errors()['appointment_time'][0] ?? 'refused';
        }

        return null;
    }

    private function violation(string $date, string $from, int $minutes = 15, ?int $branchId = null): ?string
    {
        $start = Carbon::parse("$date $from");

        return app(DoctorAvailabilityService::class)->violation($this->rao->id, $branchId ?? $this->main->id, $start, $start->copy()->addMinutes($minutes));
    }

    // ═══ the rules ═══

    public function test_a_doctor_with_no_schedule_can_be_booked_at_any_time(): void
    {
        $this->assertFalse(app(DoctorAvailabilityService::class)->isRestricted($this->rao->id));
        $this->assertNull($this->refusal(['appointment_date' => self::SUN, 'appointment_time' => '03:00']));
        $this->assertNull($this->violation(self::SUN, '23:00', 30));
    }

    public function test_inside_working_hours_is_fine_and_the_edges_are_inclusive(): void
    {
        $this->weekdaysAtMain();

        $this->assertNull($this->violation(self::MON, '09:00'));                 // first slot of the day
        $this->assertNull($this->violation(self::MON, '16:45'));                 // ends exactly at closing time
        $this->assertNull($this->violation(self::MON, '12:45'));                 // ends exactly when the break starts
        $this->assertNull($this->violation(self::MON, '14:00'));                 // starts exactly when the break ends
        $this->assertNull($this->refusal(['appointment_time' => '10:00']));
    }

    public function test_outside_working_hours_is_refused_with_the_hours_in_the_message(): void
    {
        $this->weekdaysAtMain();

        $this->assertStringContainsString('outside the doctor', (string) $this->violation(self::MON, '08:45'));
        $this->assertStringContainsString('09:00 AM to 05:00 PM', (string) $this->violation(self::MON, '08:45'));
        $this->assertNotNull($this->violation(self::MON, '16:50'));              // would run past closing time
        $this->assertNotNull($this->violation(self::MON, '23:00'));
        $this->assertNotNull($this->refusal(['appointment_time' => '07:00']));
        $this->assertSame(0, Appointment::count());
    }

    public function test_a_day_the_doctor_does_not_work_is_refused(): void
    {
        $this->weekdaysAtMain();

        $this->assertStringContainsString('does not work on Saturdays', (string) $this->violation(self::SAT, '10:00'));
        $this->assertStringContainsString('does not work on Sundays', (string) $this->violation(self::SUN, '10:00'));
        $this->assertNotNull($this->refusal(['appointment_date' => self::SAT, 'appointment_time' => '10:00']));
    }

    public function test_the_break_is_refused_even_when_only_partly_overlapped(): void
    {
        $this->weekdaysAtMain();

        $this->assertStringContainsString('break', (string) $this->violation(self::MON, '13:00'));
        $this->assertStringContainsString('01:00 PM to 02:00 PM', (string) $this->violation(self::MON, '13:30'));
        $this->assertNotNull($this->violation(self::MON, '12:50'));              // 12:50-13:05 touches the break
        $this->assertNotNull($this->violation(self::MON, '13:50'));              // 13:50-14:05 too
        $this->assertNotNull($this->violation(self::MON, '12:30', 120));         // swallows it whole
    }

    public function test_hours_belong_to_a_branch(): void
    {
        $this->weekdaysAtMain();

        // works at main, nothing is set for north: he is not there
        $this->assertSame('The doctor has no working hours at this branch.', $this->violation(self::MON, '10:00', 15, $this->north->id));

        // a Saturday clinic at north only
        DoctorSchedule::create(['doctor_id' => $this->rao->id, 'branch_id' => $this->north->id, 'weekday' => 6, 'start_time' => '10:00', 'end_time' => '13:00', 'slot_minutes' => 20]);
        $this->assertNull($this->violation(self::SAT, '10:00', 15, $this->north->id));
        $this->assertNotNull($this->violation(self::SAT, '10:00', 15, $this->main->id));      // not on Saturdays at main
        $this->assertNotNull($this->violation(self::MON, '10:00', 15, $this->north->id));     // and no Mondays at north
        $this->assertStringContainsString('does not work on Mondays at this branch', (string) $this->violation(self::MON, '10:00', 15, $this->north->id));
    }

    public function test_booking_uses_the_branch_being_worked_in(): void
    {
        $this->weekdaysAtMain();
        $current = app(CurrentBranch::class);

        $current->set($this->north, $this->north);
        try {
            $this->assertNotNull($this->refusal(['appointment_time' => '10:00']));      // no hours at north
        } finally {
            $current->clear();
        }
        $current->set($this->main, $this->main);
        try {
            $this->assertNull($this->refusal(['appointment_time' => '10:00']));
        } finally {
            $current->clear();
        }
    }

    // ═══ leave and blocked time ═══

    private function leave(string $from, string $to, ?int $branchId = null, string $kind = 'leave', ?string $reason = null): DoctorTimeOff
    {
        return DoctorTimeOff::create(['doctor_id' => $this->rao->id, 'branch_id' => $branchId, 'starts_at' => $from, 'ends_at' => $to, 'kind' => $kind, 'reason' => $reason]);
    }

    public function test_leave_refuses_bookings_with_or_without_a_schedule(): void
    {
        $this->leave('2026-11-16 00:00', '2026-11-18 00:00', null, 'leave', 'Conference');   // Monday and Tuesday

        $msg = (string) $this->violation(self::MON, '10:00');
        $this->assertStringContainsString('not available', $msg);
        $this->assertStringContainsString('Conference', $msg);
        $this->assertNotNull($this->violation(self::TUE, '16:00'));
        $this->assertNull($this->violation('2026-11-18', '10:00'));                      // Wednesday is fine
        $this->assertNotNull($this->refusal(['appointment_time' => '10:00']));
    }

    public function test_a_blocked_stretch_only_blocks_that_stretch(): void
    {
        $this->leave('2026-11-16 11:00', '2026-11-16 12:00', null, 'blocked', 'Surgery');

        $this->assertNull($this->violation(self::MON, '10:45'));       // 10:45-11:00 ends as it starts
        $this->assertNotNull($this->violation(self::MON, '10:50'));
        $this->assertNotNull($this->violation(self::MON, '11:30'));
        $this->assertNull($this->violation(self::MON, '12:00'));
    }

    public function test_leave_at_one_branch_does_not_block_another(): void
    {
        $this->weekdaysAtMain();
        DoctorSchedule::create(['doctor_id' => $this->rao->id, 'branch_id' => $this->north->id, 'weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00', 'slot_minutes' => 15]);
        $this->leave('2026-11-16 00:00', '2026-11-17 00:00', $this->north->id);

        $this->assertNull($this->violation(self::MON, '10:00', 15, $this->main->id));
        $this->assertNotNull($this->violation(self::MON, '10:00', 15, $this->north->id));
    }

    public function test_leave_of_another_doctor_changes_nothing(): void
    {
        $iyer = Doctor::factory()->create(['name' => 'Dr. Iyer']);
        DoctorTimeOff::create(['doctor_id' => $iyer->id, 'starts_at' => '2026-11-16 00:00', 'ends_at' => '2026-11-17 00:00', 'kind' => 'leave']);

        $this->assertNull($this->violation(self::MON, '10:00'));
    }

    public function test_an_appointment_must_end_on_the_day_it_starts(): void
    {
        $this->assertSame('An appointment must finish on the same day it starts.', $this->violation(self::MON, '23:50', 30));
    }

    // ═══ the double-booking rule is separate and still there ═══

    public function test_working_hours_cannot_be_overridden_by_book_anyway_but_double_booking_still_can(): void
    {
        $this->weekdaysAtMain();
        $svc = app(AppointmentService::class);
        $svc->book($this->payload(['appointment_time' => '10:00']));

        // same slot, different patient: "book anyway" lets it through
        $second = Patient::factory()->create();
        $svc->book($this->payload(['appointment_time' => '10:00', 'patient_id' => $second->id]), true);
        $this->assertSame(2, Appointment::count());

        // but "book anyway" does not open the clinic at 7 a.m.
        $this->expectException(ValidationException::class);
        $svc->book($this->payload(['appointment_time' => '07:00', 'patient_id' => $second->id]), true);
    }

    public function test_editing_and_rescheduling_obey_the_same_hours(): void
    {
        $this->weekdaysAtMain();
        $a = $this->book(['appointment_time' => '10:00']);
        $svc = app(AppointmentService::class);

        try {
            $svc->reschedule($a, ['appointment_date' => self::SAT, 'appointment_time' => '10:00']);
            $this->fail('Saturday should be refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('appointment_time', $e->errors());
        }
        try {
            $svc->update($a, $this->payload(['appointment_time' => '13:15']));
            $this->fail('the break should be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('break', $e->errors()['appointment_time'][0]);
        }
        $this->assertSame('10:00', substr($a->fresh()->appointment_time, 0, 5));
        $this->assertNotNull($svc->reschedule($a, ['appointment_date' => self::TUE, 'appointment_time' => '15:00']));
    }

    // ═══ free slots ═══

    public function test_free_slots_skip_the_break_booked_times_and_the_past(): void
    {
        $this->weekdaysAtMain(slot: 60);
        $this->book(['appointment_time' => '10:00', 'duration_minutes' => 60]);
        $svc = app(DoctorAvailabilityService::class);

        $slots = $svc->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 60);
        $this->assertSame(['09:00', '11:00', '12:00', '14:00', '15:00', '16:00'], $slots);   // 10:00 taken, 13:00 is the break

        // 30-minute visits on a 60-minute step: one hour apart, 10:00-10:30 collides with the booking
        $this->assertNotContains('10:00', $svc->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 30));
        $this->assertContains('09:00', $svc->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 30));

        // ignoring that appointment (when moving it) frees its own slot
        $own = Appointment::first();
        $this->assertContains('10:00', $svc->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 60, $own->id));
    }

    public function test_free_slots_for_today_start_after_now(): void
    {
        $this->travelTo(Carbon::parse(self::MON.' 11:30:00'));
        $this->weekdaysAtMain(slot: 60);

        $slots = app(DoctorAvailabilityService::class)->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 60);
        $this->assertSame(['12:00', '14:00', '15:00', '16:00'], $slots);
    }

    public function test_free_slots_are_empty_on_a_day_off_and_null_without_a_schedule(): void
    {
        $this->assertNull(app(DoctorAvailabilityService::class)->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 15));   // no schedule: "any time"

        $this->weekdaysAtMain();
        $svc = app(DoctorAvailabilityService::class);   // a fresh one: the service remembers a doctor's week for the length of one request
        $this->assertSame([], $svc->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::SUN), 15));
        $this->leave('2026-11-16 00:00', '2026-11-17 00:00');
        $this->assertSame([], app(DoctorAvailabilityService::class)->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 15));
    }

    public function test_a_booking_at_another_branch_takes_the_slot_too(): void
    {
        $this->weekdaysAtMain(slot: 60);
        DoctorSchedule::create(['doctor_id' => $this->rao->id, 'branch_id' => $this->north->id, 'weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00', 'slot_minutes' => 60]);

        $current = app(CurrentBranch::class);
        $current->set($this->north, $this->north);
        try {
            $this->book(['appointment_time' => '09:00', 'duration_minutes' => 60, 'patient_id' => Patient::factory()->create()->id]);
        } finally {
            $current->clear();
        }

        $slots = app(DoctorAvailabilityService::class)->freeSlots($this->rao->id, $this->main->id, Carbon::parse(self::MON), 60);
        $this->assertNotContains('09:00', $slots);            // he is at the north branch then
        $this->assertContains('10:00', $slots);
    }

    public function test_the_shading_describes_off_hours_breaks_leave_and_days_off(): void
    {
        $this->weekdaysAtMain();
        $this->leave('2026-11-17 00:00', '2026-11-18 00:00', null, 'leave', 'Family function');   // all of Tuesday

        $events = collect(app(DoctorAvailabilityService::class)->shading($this->rao->id, $this->main->id, Carbon::parse(self::MON), Carbon::parse(self::SUN)));

        $this->assertTrue($events->every(fn ($e) => $e['display'] === 'background'));
        $monday = $events->filter(fn ($e) => str_starts_with($e['start'], self::MON) && ! $e['allDay']);
        $this->assertContains('2026-11-16T13:00:00', $monday->where('extendedProps.kind', 'break')->pluck('start')->all());
        $this->assertContains('2026-11-16T09:00:00', $monday->where('extendedProps.kind', 'off')->pluck('end')->all());       // before opening
        $this->assertContains('2026-11-16T17:00:00', $monday->where('extendedProps.kind', 'off')->pluck('start')->all());     // after closing
        $this->assertSame(['Not working', 'Not working'], $events->where('allDay', true)->where('extendedProps.kind', 'off')->pluck('title')->all());   // Sat + Sun
        $leave = $events->firstWhere('extendedProps.kind', 'leave');
        $this->assertTrue($leave['allDay']);                                       // a whole day, so month view can show it
        $this->assertSame('Leave: Family function', $leave['title']);
        // a doctor with no schedule and no leave has nothing to shade
        $this->assertSame([], app(DoctorAvailabilityService::class)->shading(Doctor::factory()->create()->id, $this->main->id, Carbon::parse(self::MON), Carbon::parse(self::SUN)));
    }

    // ═══ the feeds ═══

    public function test_the_availability_and_slot_feeds(): void
    {
        $this->weekdaysAtMain(slot: 30);

        $this->actingAs($this->rita)->getJson('/appointments/calendar/availability?'.http_build_query(['start' => '2026-11-16T00:00:00Z', 'end' => '2026-11-23T00:00:00Z', 'doctor_id' => $this->rao->id]))
            ->assertOk()->assertJsonPath('restricted', true)->assertJsonPath('slotMinutes', 30)->assertJsonStructure(['events' => [['start', 'end', 'display']]]);

        $res = $this->actingAs($this->rita)->getJson('/appointments/calendar/slots?'.http_build_query(['doctor_id' => $this->rao->id, 'date' => self::MON, 'duration' => 30]))
            ->assertOk()->assertJsonPath('restricted', true)->json('slots');
        $this->assertContains('09:00', $res);
        $this->assertNotContains('13:00', $res);

        // unrestricted doctor: no list, the screen offers a free time box
        $free = Doctor::factory()->create();
        $this->actingAs($this->rita)->getJson('/appointments/calendar/slots?'.http_build_query(['doctor_id' => $free->id, 'date' => self::MON]))
            ->assertOk()->assertJsonPath('restricted', false)->assertJsonPath('slots', null);
    }

    public function test_the_feeds_check_their_input(): void
    {
        $this->actingAs($this->rita)->getJson('/appointments/calendar/availability?start=2026-11-16&end=2026-11-23')->assertStatus(422)->assertJsonValidationErrors('doctor_id');
        $this->actingAs($this->rita)->getJson('/appointments/calendar/slots?doctor_id=999999&date='.self::MON)->assertStatus(422)->assertJsonValidationErrors('doctor_id');
        $this->actingAs($this->rita)->getJson('/appointments/calendar/slots?doctor_id='.$this->rao->id.'&date=2026-11-01')->assertStatus(422)->assertJsonValidationErrors('date');   // in the past
        $this->actingAs($this->rita)->getJson('/appointments/calendar/slots?doctor_id='.$this->rao->id.'&date='.self::MON.'&duration=7')->assertStatus(422)->assertJsonValidationErrors('duration');
    }

    // ═══ the schedule screen ═══

    private function week(array $overrides = []): array
    {
        $days = [];
        foreach (range(1, 7) as $n) {
            $days[$n] = $n <= 5 ? ['enabled' => 1, 'start' => '09:00', 'end' => '17:00', 'break_start' => '13:00', 'break_end' => '14:00', 'slot' => 20] : ['start' => '09:00', 'end' => '17:00', 'slot' => 15];
        }

        return array_replace_recursive($days, $overrides);
    }

    public function test_only_admins_can_open_and_change_a_schedule(): void
    {
        $url = "/doctors/{$this->rao->id}/schedule";

        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Dr. Rao')->assertSee('Usual week at')->assertSee('Main Branch')->assertSee('North Branch')->assertSee('no working hours yet');
        $this->actingAs($this->rita)->get($url)->assertForbidden();
        $this->actingAs($this->doctorUser)->get($url)->assertForbidden();
        $this->actingAs($this->rita)->put($url, ['branch_id' => $this->main->id, 'days' => $this->week()])->assertForbidden();
        $this->actingAs($this->rita)->post("/doctors/{$this->rao->id}/time-offs", ['from_date' => self::MON, 'to_date' => self::MON, 'kind' => 'leave'])->assertForbidden();
        $this->assertSame(0, DoctorSchedule::count());
    }

    public function test_the_week_is_saved_for_the_chosen_branch_and_replaced_next_time(): void
    {
        $url = "/doctors/{$this->rao->id}/schedule";

        $this->actingAs($this->admin)->put($url, ['branch_id' => $this->main->id, 'days' => $this->week()])
            ->assertRedirect("$url?branch={$this->main->id}")->assertSessionHas('success', 'Working hours saved.');

        $rows = DoctorSchedule::where('branch_id', $this->main->id)->orderBy('weekday')->get();
        $this->assertSame([1, 2, 3, 4, 5], $rows->pluck('weekday')->all());                   // Saturday and Sunday were switched off
        $this->assertSame('09:00', substr($rows[0]->start_time, 0, 5));
        $this->assertSame('13:00', substr($rows[0]->break_start, 0, 5));
        $this->assertSame(20, $rows[0]->slot_minutes);
        $this->assertSame(0, DoctorSchedule::where('branch_id', $this->north->id)->count());   // the other branch is untouched

        // the booking rules now apply
        $this->assertTrue(app(DoctorAvailabilityService::class)->isRestricted($this->rao->id));
        $this->assertNotNull($this->refusal(['appointment_date' => self::SAT]));

        // saving again replaces, it does not pile up: Wednesday off, shorter Friday, no break on Monday
        $this->actingAs($this->admin)->put($url, ['branch_id' => $this->main->id, 'days' => $this->week([
            3 => ['enabled' => 0], 5 => ['end' => '12:00', 'break_start' => '', 'break_end' => ''], 1 => ['break_start' => '', 'break_end' => ''],
        ])])->assertSessionHas('success');
        $rows = DoctorSchedule::where('branch_id', $this->main->id)->orderBy('weekday')->get();
        $this->assertSame([1, 2, 4, 5], $rows->pluck('weekday')->all());
        $this->assertNull($rows->firstWhere('weekday', 1)->break_start);
        $this->assertSame('12:00', substr($rows->firstWhere('weekday', 5)->end_time, 0, 5));

        // the saved hours come back on the screen
        $this->actingAs($this->admin)->get("$url?branch={$this->main->id}")->assertOk()->assertSee('value="12:00"', false)->assertDontSee('no working hours yet');
    }

    public function test_bad_hours_are_refused_with_the_day_named(): void
    {
        $url = "/doctors/{$this->rao->id}/schedule";
        $put = fn (array $over) => $this->actingAs($this->admin)->from($url)->put($url, ['branch_id' => $this->main->id, 'days' => $this->week($over)]);

        $put([2 => ['start' => '17:00', 'end' => '09:00']])->assertSessionHasErrors('days.2.end');
        $put([3 => ['break_start' => '08:00', 'break_end' => '09:30']])->assertSessionHasErrors('days.3.break_end');   // break starts before opening
        $put([3 => ['break_start' => '13:00', 'break_end' => '12:00']])->assertSessionHasErrors('days.3.break_end');
        $put([4 => ['break_start' => '13:00', 'break_end' => '']])->assertSessionHasErrors('days.4.break_end');         // half a break
        $put([1 => ['slot' => 7]])->assertSessionHasErrors('days.1.slot');
        $put([1 => ['start' => '']])->assertSessionHasErrors('days.1.start');
        $this->actingAs($this->admin)->put($url, ['branch_id' => 999999, 'days' => $this->week()])->assertSessionHasErrors('branch_id');
        $this->assertSame(0, DoctorSchedule::count());
    }

    public function test_saving_warns_about_upcoming_appointments_that_no_longer_fit_and_leaves_them_alone(): void
    {
        $a = $this->book(['appointment_date' => self::SAT, 'appointment_time' => '10:00']);      // allowed: no schedule yet
        $b = $this->book(['appointment_time' => '10:00', 'patient_id' => Patient::factory()->create()->id]);

        $this->actingAs($this->admin)->put("/doctors/{$this->rao->id}/schedule", ['branch_id' => $this->main->id, 'days' => $this->week()])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 existing upcoming appointment now falls outside these hours'));

        $this->assertTrue($a->fresh()->status->isOpen());                                       // nothing was cancelled or moved
        $this->assertSame(self::SAT, $a->fresh()->appointment_date->toDateString());
        $this->assertSame('10:00', substr($b->fresh()->appointment_time, 0, 5));
    }

    public function test_leave_is_added_listed_and_removed(): void
    {
        $url = "/doctors/{$this->rao->id}/time-offs";

        // whole days: no times given
        $this->actingAs($this->admin)->post($url, ['from_date' => '2026-11-20', 'to_date' => '2026-11-21', 'kind' => 'leave', 'reason' => 'Wedding', 'current_branch' => $this->main->id])
            ->assertSessionHas('success');
        $off = DoctorTimeOff::firstOrFail();
        $this->assertSame('2026-11-20 00:00:00', $off->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-22 00:00:00', $off->ends_at->format('Y-m-d H:i:s'));         // covers all of the 21st
        $this->assertNull($off->branch_id);
        $this->assertSame($this->admin->id, $off->created_by);

        $this->actingAs($this->admin)->get("/doctors/{$this->rao->id}/schedule")->assertSee('Wedding')->assertSee('Every branch');
        $this->assertNotNull($this->violation('2026-11-21', '10:00'));

        // a stretch of one day, for one branch
        $this->actingAs($this->admin)->post($url, ['from_date' => '2026-11-24', 'from_time' => '10:00', 'to_date' => '2026-11-24', 'to_time' => '12:00', 'kind' => 'blocked', 'branch_id' => $this->north->id])->assertSessionHas('success');
        $this->assertSame('2026-11-24 12:00:00', DoctorTimeOff::where('kind', 'blocked')->first()->ends_at->format('Y-m-d H:i:s'));

        // remove: bookings are accepted again
        $this->actingAs($this->admin)->delete("/doctor-time-offs/{$off->id}")->assertSessionHas('success', 'Time off removed.');
        $this->assertNull($this->violation('2026-11-21', '10:00'));
        $this->assertSame(1, DoctorTimeOff::count());
        $this->actingAs($this->rita)->delete('/doctor-time-offs/'.DoctorTimeOff::first()->id)->assertForbidden();
    }

    public function test_leave_with_a_bad_range_is_refused(): void
    {
        $url = "/doctors/{$this->rao->id}/time-offs";

        $this->actingAs($this->admin)->post($url, ['from_date' => '2026-11-21', 'to_date' => '2026-11-20', 'kind' => 'leave'])->assertSessionHasErrors('to_date');
        $this->actingAs($this->admin)->post($url, ['from_date' => '2026-11-20', 'from_time' => '15:00', 'to_date' => '2026-11-20', 'to_time' => '09:00', 'kind' => 'leave'])->assertSessionHasErrors('to_date');
        $this->actingAs($this->admin)->post($url, ['from_date' => '2026-11-20', 'to_date' => '2026-11-20', 'kind' => 'holiday'])->assertSessionHasErrors('kind');
        $this->actingAs($this->admin)->post($url, ['to_date' => '2026-11-20', 'kind' => 'leave'])->assertSessionHasErrors('from_date');
        $this->actingAs($this->admin)->post($url, ['from_date' => '2026-11-20', 'to_date' => '2026-11-20', 'kind' => 'leave', 'branch_id' => 999999])->assertSessionHasErrors('branch_id');
        $this->assertSame(0, DoctorTimeOff::count());
    }

    public function test_the_doctors_list_links_to_the_schedule(): void
    {
        $rows = $this->actingAs($this->admin)->getJson('/doctors', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

        $this->assertStringContainsString("/doctors/{$this->rao->id}/schedule", json_encode($rows, JSON_UNESCAPED_SLASHES));
        // the list itself is admin-only, so a receptionist never gets as far as the link
        $this->actingAs($this->rita)->get('/doctors')->assertForbidden();
    }

    // ═══ isolation ═══

    public function test_another_clinics_doctor_and_time_off_cannot_be_reached(): void
    {
        $other = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 1, 'is_active' => true]);
        $betaBranch = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $betaBranch->organization_id = $other->id;
        $betaBranch->save();
        $current = app(CurrentBranch::class);
        $current->set($betaBranch, $betaBranch);
        $betaDoctor = Doctor::factory()->create(['name' => 'Dr. Beta']);
        $betaOff = DoctorTimeOff::create(['doctor_id' => $betaDoctor->id, 'starts_at' => '2026-11-20 00:00', 'ends_at' => '2026-11-21 00:00', 'kind' => 'leave']);
        $current->clear();

        $this->actingAs($this->admin)->get("/doctors/{$betaDoctor->id}/schedule")->assertNotFound();
        $this->actingAs($this->admin)->put("/doctors/{$betaDoctor->id}/schedule", ['branch_id' => $this->main->id, 'days' => $this->week()])->assertNotFound();
        $this->actingAs($this->admin)->post("/doctors/{$betaDoctor->id}/time-offs", ['from_date' => self::MON, 'to_date' => self::MON, 'kind' => 'leave'])->assertNotFound();
        $this->actingAs($this->admin)->delete("/doctor-time-offs/{$betaOff->id}")->assertNotFound();
        $this->assertSame(1, DoctorTimeOff::withoutGlobalScopes()->count());

        // a branch of another clinic is not a valid choice either
        $this->actingAs($this->admin)->put("/doctors/{$this->rao->id}/schedule", ['branch_id' => $betaBranch->id, 'days' => $this->week()])->assertSessionHasErrors('branch_id');
        $this->actingAs($this->admin)->post("/doctors/{$this->rao->id}/time-offs", ['from_date' => self::MON, 'to_date' => self::MON, 'kind' => 'leave', 'branch_id' => $betaBranch->id])->assertSessionHasErrors('branch_id');
        // and the other clinic's leave does not touch our doctor ids even if they collided
        $this->assertNull($this->violation(self::MON, '10:00'));
    }
}
