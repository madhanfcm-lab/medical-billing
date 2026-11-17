<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\DoctorSchedule;
use App\Models\DoctorTimeOff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Is a doctor free at a given time, at a given branch?
 *
 * The rules, in order:
 *  1. Leave and blocked time always apply (a time-off with no branch covers every branch).
 *  2. A doctor with NO weekly schedule rows at all is unrestricted: existing clinics keep working exactly as they did.
 *  3. A doctor with a schedule may only be booked on a weekday listed for THIS branch, inside that day's hours, outside the break.
 *
 * Double-booking is a separate rule, kept in AppointmentService, because the front desk may override it ("book anyway")
 * while working hours, breaks and leave can only be changed on the doctor's schedule.
 * All times are the clinic's own (APP_TIMEZONE); nothing here converts between time zones.
 */
class DoctorAvailabilityService
{
    /** @var array<int, Collection<int, DoctorSchedule>> */
    private array $schedules = [];

    /** @return Collection<int, DoctorSchedule> every weekly row of the doctor, all branches */
    public function schedules(int $doctorId): Collection
    {
        return $this->schedules[$doctorId] ??= DoctorSchedule::query()->where('doctor_id', $doctorId)->get();
    }

    /** True when the doctor has a schedule, so bookings are checked against it. */
    public function isRestricted(int $doctorId): bool
    {
        return $this->schedules($doctorId)->isNotEmpty();
    }

    /** The reason the doctor can not take this appointment, or null when it is fine. */
    public function violation(int $doctorId, int $branchId, Carbon $start, Carbon $end): ?string
    {
        if (! $start->isSameDay($end)) {
            return 'An appointment must finish on the same day it starts.';
        }

        $off = DoctorTimeOff::query()->where('doctor_id', $doctorId)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            ->orderBy('starts_at')->first();
        if ($off) {
            return 'The doctor is not available then ('.strtolower($off->kind_label).' from '.$off->starts_at->format('d-m-Y h:i A').' to '.$off->ends_at->format('d-m-Y h:i A').($off->reason ? ': '.$off->reason : '').'). Pick another time.';
        }

        $rows = $this->schedules($doctorId);
        if ($rows->isEmpty()) {
            return null;
        }

        $row = $rows->first(fn (DoctorSchedule $r) => (int) $r->branch_id === $branchId && $r->weekday === $start->dayOfWeekIso);
        if (! $row) {
            return $rows->contains('branch_id', $branchId)
                ? 'The doctor does not work on '.$start->format('l').'s at this branch. Pick a working day.'
                : 'The doctor has no working hours at this branch.';
        }

        $opens = $this->at($start, $row->start_time);
        $closes = $this->at($start, $row->end_time);
        if ($start->lt($opens) || $end->gt($closes)) {
            return 'That is outside the doctor\'s working hours ('.$opens->format('h:i A').' to '.$closes->format('h:i A').').';
        }

        if ($row->break_start && $row->break_end) {
            $breakStart = $this->at($start, $row->break_start);
            $breakEnd = $this->at($start, $row->break_end);
            if ($start->lt($breakEnd) && $end->gt($breakStart)) {
                return 'That falls in the doctor\'s break ('.$breakStart->format('h:i A').' to '.$breakEnd->format('h:i A').').';
            }
        }

        return null;
    }

    /**
     * Start times the doctor can take on a day, for a given length. Null means the doctor has no schedule (any time is allowed),
     * so the screen should offer a free time box instead of a list.
     *
     * @return list<string>|null "HH:MM" values
     */
    public function freeSlots(int $doctorId, int $branchId, Carbon $date, int $minutes, ?int $ignoreAppointmentId = null): ?array
    {
        $rows = $this->schedules($doctorId);
        if ($rows->isEmpty()) {
            return null;
        }
        $row = $rows->first(fn (DoctorSchedule $r) => (int) $r->branch_id === $branchId && $r->weekday === $date->dayOfWeekIso);
        if (! $row) {
            return [];
        }

        // the doctor can only be in one place, so bookings at any branch take a slot
        $taken = Appointment::withoutGlobalScope('branch')->open()
            ->where('doctor_id', $doctorId)->whereDate('appointment_date', $date->toDateString())
            ->when($ignoreAppointmentId, fn ($q) => $q->whereKeyNot($ignoreAppointmentId))
            ->get(['id', 'appointment_date', 'appointment_time', 'duration_minutes'])
            ->map(fn (Appointment $a) => [$a->starts_at, $a->ends_at]);

        $slots = [];
        $step = max(5, (int) $row->slot_minutes);
        $cursor = $this->at($date, $row->start_time);
        $closes = $this->at($date, $row->end_time);
        $now = now();

        while ($cursor->copy()->addMinutes($minutes)->lte($closes)) {
            $end = $cursor->copy()->addMinutes($minutes);
            $free = $cursor->gt($now)
                && $this->violation($doctorId, $branchId, $cursor->copy(), $end) === null
                && $taken->every(fn (array $t) => ! ($t[0]->lt($end) && $t[1]->gt($cursor)));
            if ($free) {
                $slots[] = $cursor->format('H:i');
            }
            $cursor->addMinutes($step);
        }

        return $slots;
    }

    /**
     * What to grey out on the calendar for one doctor at one branch between two dates (inclusive): days off, the hours before
     * and after work, the break, and leave. Null when the doctor has no schedule and no leave (nothing to shade).
     *
     * @return list<array<string, mixed>> FullCalendar background events, times as local "Y-m-d\TH:i:s" strings
     */
    public function shading(int $doctorId, int $branchId, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        if ($from->diffInDays($to) > 62) {
            $to = $from->copy()->addDays(62);
        }

        $rows = $this->schedules($doctorId);
        $out = [];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($rows->isEmpty()) {
                break;
            }
            $row = $rows->first(fn (DoctorSchedule $r) => (int) $r->branch_id === $branchId && $r->weekday === $day->dayOfWeekIso);
            if (! $row) {
                $out[] = $this->band($day->copy()->startOfDay(), $day->copy()->addDay()->startOfDay(), 'Not working', 'off', true);

                continue;
            }
            $opens = $this->at($day, $row->start_time);
            $closes = $this->at($day, $row->end_time);
            $out[] = $this->band($day->copy()->startOfDay(), $opens, 'Off hours', 'off');
            $out[] = $this->band($closes, $day->copy()->addDay()->startOfDay(), 'Off hours', 'off');
            if ($row->break_start && $row->break_end) {
                $out[] = $this->band($this->at($day, $row->break_start), $this->at($day, $row->break_end), 'Break', 'break');
            }
        }

        $offs = DoctorTimeOff::query()->where('doctor_id', $doctorId)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where('starts_at', '<', $to->copy()->addDay())->where('ends_at', '>', $from)->get();
        foreach ($offs as $off) {
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                $dayStart = $day->copy()->startOfDay();
                $dayEnd = $day->copy()->addDay()->startOfDay();
                $s = $off->starts_at->gt($dayStart) ? $off->starts_at->copy() : $dayStart;
                $e = $off->ends_at->lt($dayEnd) ? $off->ends_at->copy() : $dayEnd;
                if ($s->lt($e)) {
                    $out[] = $this->band($s, $e, $off->kind_label.($off->reason ? ': '.$off->reason : ''), 'leave', $s->equalTo($dayStart) && $e->equalTo($dayEnd));
                }
            }
        }

        return $out;
    }

    /** A time such as "09:00:00" on the given day. */
    private function at(Carbon $day, string $time): Carbon
    {
        return $day->copy()->setTimeFromTimeString($time);
    }

    /** @return array<string, mixed> */
    private function band(Carbon $start, Carbon $end, string $title, string $kind, bool $allDay = false): array
    {
        return [
            'start' => $allDay ? $start->toDateString() : $start->format('Y-m-d\TH:i:s'),
            'end' => $allDay ? $end->toDateString() : $end->format('Y-m-d\TH:i:s'),
            'allDay' => $allDay, 'display' => 'background', 'title' => $title,
            'classNames' => ['fc-unavailable', 'fc-unavailable-'.$kind],
            'extendedProps' => ['kind' => $kind],
        ];
    }
}
