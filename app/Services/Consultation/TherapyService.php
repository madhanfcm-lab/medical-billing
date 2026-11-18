<?php

namespace App\Services\Consultation;

use App\Enums\Specialty;
use App\Enums\TherapyPlanStatus;
use App\Models\Patient;
use App\Models\TherapyPlan;
use App\Models\TherapySession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Physiotherapy plans and sessions: planned sessions, sessions given in order, and the pain-progress figures behind the chart. */
class TherapyService
{
    public function __construct(private readonly ConsultationTemplates $templates) {}

    /** The pick-list of modalities offered when a session is logged (from the physiotherapy template file). @return list<string> */
    public function modalities(): array
    {
        return array_values((array) ($this->templates->for(Specialty::Physiotherapy)->extra('modalities', [])));
    }

    /** @param  array<string, mixed>  $data  validated: title, body_region, diagnosis, goals, planned_sessions, start_date, doctor_id, visit_id */
    public function createPlan(Patient $patient, array $data): TherapyPlan
    {
        $plan = (new TherapyPlan)->belongToPatient($patient);
        $plan->fill($data + ['status' => TherapyPlanStatus::Active->value]);
        $plan->save();

        return $plan;
    }

    /** @param  array<string, mixed>  $data */
    public function updatePlan(TherapyPlan $plan, array $data): TherapyPlan
    {
        return DB::transaction(function () use ($plan, $data) {
            $locked = TherapyPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $done = TherapySession::query()->where('therapy_plan_id', $locked->id)->count();
            if (isset($data['planned_sessions']) && (int) $data['planned_sessions'] < $done) {
                throw ValidationException::withMessages(['planned_sessions' => __(':n sessions are already recorded: the plan cannot have fewer.', ['n' => $done])]);
            }
            $locked->fill($data)->save();

            return $locked;
        });
    }

    /**
     * Log the next session. The number is assigned under a lock so two people logging at once never share one; sessions beyond the
     * planned number are refused (raise the plan first), and so are sessions on a plan that is completed or cancelled.
     *
     * @param  array<string, mixed>  $data  validated: session_date, pain_before, pain_after, modalities, exercises, notes, doctor_id, visit_id
     *
     * @throws ValidationException
     */
    public function addSession(TherapyPlan $plan, array $data): TherapySession
    {
        return DB::transaction(function () use ($plan, $data) {
            $locked = TherapyPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== TherapyPlanStatus::Active) {
                throw ValidationException::withMessages(['session_date' => __('This plan is :s: reactivate it to log sessions.', ['s' => mb_strtolower($locked->status->label())])]);
            }
            $count = TherapySession::query()->where('therapy_plan_id', $locked->id)->count();
            if ($count >= $locked->planned_sessions) {
                throw ValidationException::withMessages(['session_date' => __('All :n planned sessions are recorded. Raise the planned sessions to add more.', ['n' => $locked->planned_sessions])]);
            }

            $session = new TherapySession;
            $session->fill($data);
            $session->therapy_plan_id = $locked->id;
            $session->patient_id = $locked->patient_id;
            $session->branch_id = $locked->branch_id;
            $session->organization_id = $locked->organization_id;
            $session->session_no = ((int) TherapySession::query()->where('therapy_plan_id', $locked->id)->max('session_no')) + 1;
            $session->save();

            return $session;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateSession(TherapySession $session, array $data): TherapySession
    {
        $session->fill($data)->save();

        return $session;
    }

    public function setStatus(TherapyPlan $plan, TherapyPlanStatus $status): TherapyPlan
    {
        return DB::transaction(function () use ($plan, $status) {
            $locked = TherapyPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $locked->status = $status;
            $locked->save();

            return $locked;
        });
    }

    /**
     * The numbers behind the progress chart and the summary line.
     *
     * @return array{points: list<array{no: int, date: string, before: int, after: int}>, done: int, planned: int, first_before: ?int, last_after: ?int, change: ?int, relief_average: ?float}
     */
    public function progress(TherapyPlan $plan): array
    {
        $sessions = $plan->relationLoaded('sessions') ? $plan->sessions : $plan->sessions()->get();
        $points = $sessions->map(fn (TherapySession $s) => ['no' => $s->session_no, 'date' => $s->session_date->toDateString(), 'before' => $s->pain_before, 'after' => $s->pain_after])->values()->all();
        $first = $sessions->first();
        $last = $sessions->last();

        return [
            'points' => $points,
            'done' => $sessions->count(),
            'planned' => $plan->planned_sessions,
            'first_before' => $first?->pain_before,
            'last_after' => $last?->pain_after,
            'change' => $first && $last ? $first->pain_before - $last->pain_after : null,   // positive = pain went down
            'relief_average' => $sessions->isEmpty() ? null : round($sessions->avg(fn (TherapySession $s) => $s->pain_before - $s->pain_after), 1),
        ];
    }
}
