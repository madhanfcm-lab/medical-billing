<?php

namespace App\Services\Consultation;

use App\Enums\ConsultationStatus;
use App\Enums\Specialty;
use App\Models\ConsultationDiagnosis;
use App\Models\FollowUp;
use App\Models\Organization;
use App\Models\PatientPrescription;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitConsultation;
use App\Services\AppointmentService;
use App\Services\FollowUpService;
use App\Services\SpecialtyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The rules of the consultation engine: which specialties a visit can be documented for, saving a draft or finalizing, reopening, and the
 * follow-up that a template's follow-up date creates. The content rules (fields, ranges, required) come from the template via
 * ConsultationValidator; the people rules (who may see or change) live in VisitConsultationPolicy.
 */
class ConsultationService
{
    public function __construct(
        private readonly ConsultationTemplates $templates,
        private readonly SpecialtyService $specialties,
        private readonly FollowUpService $followUps,
    ) {}

    /** The template for a specialty key from a URL, or null when that is not a usable module for the signed-in clinic (callers answer 404). */
    public function templateFor(string $specialty): ?ConsultationTemplate
    {
        $key = Specialty::tryFrom($specialty);
        if ($key === null) {
            return null;
        }
        if ($key === Specialty::Custom && ($this->usesFallback() || $this->visitHasGeneralConsultation())) {
            return $this->templates->fallback();
        }
        if (! $this->specialties->allowsCurrent($key)) {
            return null;
        }

        return $this->templates->find($key);
    }

    /** A general consultation already written for the visit in the URL stays reachable even after the clinic enables specialties. */
    private function visitHasGeneralConsultation(): bool
    {
        $visit = request()->route('visit');

        return $visit instanceof Visit && VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', Specialty::Custom->value)->exists();
    }

    /**
     * True when the clinic has no enabled specialty that has a consultation template. Doctors would otherwise have nothing to write in, so the
     * general (basic) consultation serves every visit. This never enables a specialty or changes a setting.
     */
    public function usesFallback(?Organization $organization = null): bool
    {
        $organization ??= ($id = $this->specialties->currentOrganizationId()) ? Organization::query()->find($id) : null;
        if ($organization === null || $this->templates->fallback() === null) {
            return false;
        }

        return $this->specialties->enabledFor($organization)->filter(fn (Specialty $s) => $this->templates->has($s))->isEmpty();
    }

    /**
     * Where "start the consultation" should land for this visit, decided without asking when a safe default exists:
     * the only usable consultation, else the one already started, else the clinic's primary specialty; several and none of those = the doctor chooses.
     *
     * @return array{usable: bool, specialty: ?Specialty, needs_choice: bool}
     */
    public function target(Visit $visit, User $user): array
    {
        $rows = collect($this->panel($visit, $user))->filter(fn ($r) => $r['can_manage'])->values();
        if ($rows->isEmpty()) {
            return ['usable' => false, 'specialty' => null, 'needs_choice' => false];
        }
        if ($rows->count() === 1) {
            return ['usable' => true, 'specialty' => $rows->first()['specialty'], 'needs_choice' => false];
        }

        $started = $rows->filter(fn ($r) => $r['consultation'] !== null)->values();
        if ($started->count() === 1) {
            return ['usable' => true, 'specialty' => $started->first()['specialty'], 'needs_choice' => false];
        }
        // The doctor's own specialty: the one consulting (else the visit's doctor) practises exactly one of these, so open that one without asking.
        $doctor = $user->doctorProfile ?? $visit->doctor;
        $mine = $doctor ? $rows->filter(fn ($r) => in_array($r['specialty']->value, $doctor->specialtyKeys(), true))->values() : collect();
        if ($mine->count() === 1) {
            return ['usable' => true, 'specialty' => $mine->first()['specialty'], 'needs_choice' => false];
        }

        $primary = Organization::query()->find($visit->organization_id)?->primary_specialty;
        $match = ($mine->isNotEmpty() ? $mine : $rows)->first(fn ($r) => $r['specialty']->value === $primary);

        return $match !== null
            ? ['usable' => true, 'specialty' => $match['specialty'], 'needs_choice' => false]
            : ['usable' => true, 'specialty' => null, 'needs_choice' => true];
    }

    public function templates(): ConsultationTemplates
    {
        return $this->templates;
    }

    /**
     * What the panel on the visit page shows: one row per specialty the clinic has enabled and that has a template, with the
     * consultation already started for this visit (if any). Empty for people who may not read consultations.
     *
     * @return list<array{specialty: Specialty, template: ConsultationTemplate, consultation: ?VisitConsultation, can_manage: bool}>
     */
    public function panel(Visit $visit, User $user): array
    {
        if (! $user->can('consultations.view') || ! $user->can('view', $visit)) {
            return [];
        }
        $organization = Organization::query()->find($visit->organization_id);
        if ($organization === null) {
            return [];
        }

        $existing = VisitConsultation::query()->where('visit_id', $visit->id)->get()->keyBy('specialty');
        $canManage = $user->can('consultations.manage') && $user->can('update', $visit);
        $rows = [];
        foreach ($this->specialties->enabledFor($organization) as $specialty) {
            $template = $this->templates->find($specialty);
            if ($template === null) {
                continue;
            }
            $rows[] = ['specialty' => $specialty, 'template' => $template, 'consultation' => $existing->get($specialty->value), 'can_manage' => $canManage];
        }

        // No enabled specialty has a template: the general consultation stands in, so the doctor is never left without a form.
        // A general consultation already written for this visit also stays listed after the clinic later enables specialties.
        if (($rows === [] && $this->usesFallback($organization)) || ($existing->has(Specialty::Custom->value) && ! collect($rows)->contains(fn ($r) => $r['specialty'] === Specialty::Custom))) {
            $rows[] = ['specialty' => Specialty::Custom, 'template' => $this->templates->fallback(), 'consultation' => $existing->get(Specialty::Custom->value), 'can_manage' => $canManage];
        }

        return $rows;
    }

    /** Fields that describe THIS visit's problem or are measured today: never carried from an earlier visit. */
    private const NOT_CARRIED = ['complaint', 'complaint_duration', 'complaint_severity', 'follow_up_date'];

    /**
     * What "Copy from the previous visit" may fill in: the written fields (history, examination, diagnosis, advice, plan ...) of this patient's latest
     * consultation FOR THE SAME SPECIALTY. Today's complaint, measurements and dates are never carried. The screen only fills fields the doctor has not
     * typed in, and nothing is saved until the doctor saves.
     *
     * @return array{date: mixed, values: array<string, string>}|null
     */
    public function carryOver(Visit $visit, ConsultationTemplate $template): ?array
    {
        $previous = VisitConsultation::query()->where('patient_id', $visit->patient_id)->where('visit_id', '!=', $visit->id)->where('specialty', $template->specialty->value)
            ->with('visit:id,visit_date')->latest('id')->first();
        if ($previous === null) {
            return null;
        }
        $data = (array) $previous->data;
        $values = [];
        foreach ($template->fields() as $key => $field) {
            if (in_array($key, self::NOT_CARRIED, true) || ! in_array($field['type'] ?? 'text', ['text', 'textarea', 'select'], true)) {
                continue;
            }
            if (isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '') {
                $values[$key] = $data[$key];
            }
        }

        return $values === [] ? null : ['date' => $previous->visit?->visit_date ?? $previous->created_at, 'values' => $values];
    }

    /** The vital-sign keys shown from the previous consultation (the general medicine and basic templates share these names). */
    private const VITAL_KEYS = ['bp_sys' => 'BP systolic', 'bp_dia' => 'BP diastolic', 'pulse' => 'Pulse', 'temperature' => 'Temperature', 'spo2' => 'SpO2', 'resp_rate' => 'Respiratory rate', 'weight_kg' => 'Weight', 'height_cm' => 'Height', 'bmi' => 'BMI'];

    /**
     * What the doctor needs beside the form: the patient's active conditions and current medicines (only when they may read records), and
     * the previous consultation of this patient (date, doctor, diagnoses and the vitals recorded then).
     *
     * @return array{records: array<string, mixed>, previous: ?array{date: mixed, doctor: ?string, diagnoses: list<string>, vitals: array<string, mixed>, visit_id: int}}
     */
    public function patientContext(Visit $visit, User $user): array
    {
        $patient = $visit->patient ?? $visit->loadMissing('patient')->patient;
        $records = app(\App\Services\PatientRecordService::class)->alertSummary($patient, $user);

        $previous = VisitConsultation::query()->where('patient_id', $visit->patient_id)->where('visit_id', '!=', $visit->id)
            ->with(['diagnoses', 'doctor:id,name', 'visit:id,visit_date'])->latest('id')->first();
        $summary = null;
        if ($previous !== null) {
            $data = (array) $previous->data;
            $vitals = [];
            foreach (self::VITAL_KEYS as $key => $label) {
                if (isset($data[$key]) && $data[$key] !== '') {
                    $vitals[$label] = $data[$key];
                }
            }
            $summary = [
                'date' => $previous->visit?->visit_date ?? $previous->created_at, 'doctor' => $previous->doctor?->name, 'visit_id' => (int) $previous->visit_id,
                'diagnoses' => $previous->diagnoses->pluck('diagnosis')->all() ?: array_filter([(string) ($data['diagnosis'] ?? '')]),
                'vitals' => $vitals, 'final' => $previous->isFinal(),
            ];
        }

        return ['records' => $records, 'previous' => $summary];
    }

    public function find(Visit $visit, Specialty $specialty): ?VisitConsultation
    {
        return VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', $specialty->value)->first();
    }

    /** The visit's prescriptions (Phase 4 records, reused as they are). */
    public function prescriptions(Visit $visit, bool $finalOnly = false)
    {
        return PatientPrescription::query()->where('visit_id', $visit->id)->when($finalOnly, fn ($q) => $q->where('status', PatientPrescription::FINAL))
            ->withCount('items')->latest('prescribed_on')->latest('id')->get();
    }

    /**
     * Save the consultation as a draft, or finalize it. A final consultation is read-only until it is reopened.
     *
     * @param  array<string, mixed>  $data  validated and normalized by ConsultationValidator
     * @param  list<array{diagnosis: string, code: ?string, notes: ?string}>  $additionalDiagnoses  the doctor's additional diagnoses
     * @param  array{code?: ?string, notes?: ?string}  $primary  the optional code and notes of the primary diagnosis (the template's "diagnosis" value)
     * @return array{consultation: VisitConsultation, follow_up: ?string} follow_up: created | updated | skipped | null
     *
     * @throws ValidationException when the consultation is already final
     */
    public function save(Visit $visit, ConsultationTemplate $template, array $data, bool $final, User $user, array $additionalDiagnoses = [], array $primary = []): array
    {
        return DB::transaction(function () use ($visit, $template, $data, $final, $user, $additionalDiagnoses, $primary) {
            // Lock the visit first so two people opening the same consultation cannot both create it (unique visit + specialty).
            Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $consultation = VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', $template->specialty->value)->lockForUpdate()->first();

            if ($consultation?->isFinal()) {
                throw ValidationException::withMessages(['consultation' => __('This consultation is final. Reopen it to change it.')]);
            }

            $consultation ??= (new VisitConsultation)->belongToVisit($visit);
            $consultation->fill([
                'specialty' => $template->specialty->value, 'template_key' => $template->key(), 'template_version' => $template->version(),
                'data' => $data,
            ]);
            if ($final) {
                $consultation->status = ConsultationStatus::Final;
                $consultation->finalized_at = now();
                $consultation->finalized_by = $user->id;
            } else {
                $consultation->status = ConsultationStatus::Draft;
            }
            $consultation->save();

            $this->syncDiagnoses($consultation, $data, $primary, $additionalDiagnoses);

            // The doctor has begun (or finished) the visit: the waiting queue follows, so nobody has to press a second button.
            $appointments = app(AppointmentService::class);
            if ($final) {
                $this->writeBackToVisit($visit, $data);
                $appointments->completeForVisit($visit);
            } else {
                $appointments->markStartedForVisit($visit);
            }

            $followUp = $final ? $this->syncFollowUp($consultation, $template, $visit, $user) : null;

            return ['consultation' => $consultation, 'follow_up' => $followUp];
        });
    }

    /**
     * The diagnoses of a consultation as rows: position 0 is the template's "diagnosis" value (the primary one, with its optional code and
     * notes), the rest are the additional ones in the order typed. Replaced as a set on every save of a draft (a final consultation is read-only,
     * so its rows never change until it is reopened).
     *
     * @param  array<string, mixed>  $data
     * @param  array{code?: ?string, notes?: ?string}  $primary
     * @param  list<array{diagnosis: string, code: ?string, notes: ?string}>  $additional
     */
    private function syncDiagnoses(VisitConsultation $consultation, array $data, array $primary, array $additional): void
    {
        ConsultationDiagnosis::query()->where('visit_consultation_id', $consultation->id)->delete();

        $rows = [];
        $text = trim((string) ($data['diagnosis'] ?? ''));
        if ($text !== '') {
            $rows[] = ['is_primary' => true, 'diagnosis' => Str::limit(preg_replace('/\s+/', ' ', $text), 255, ''), 'code' => $primary['code'] ?? null, 'notes' => $primary['notes'] ?? null];
        }
        foreach ($additional as $row) {
            $rows[] = ['is_primary' => false, 'diagnosis' => $row['diagnosis'], 'code' => $row['code'] ?? null, 'notes' => $row['notes'] ?? null];
        }

        foreach ($rows as $i => $row) {
            $diagnosis = new ConsultationDiagnosis($row + ['position' => $i]);
            $diagnosis->forceFill([
                'visit_consultation_id' => $consultation->id, 'visit_id' => $consultation->visit_id, 'patient_id' => $consultation->patient_id,
                'branch_id' => $consultation->branch_id, 'organization_id' => $consultation->organization_id,
            ])->save();
        }
    }

    /**
     * Finalizing writes the clinical summary back onto the visit, so the visit page, bills and older screens show what the doctor wrote
     * instead of the stale text typed at the desk. The complaint and diagnosis follow the consultation; the treatment is only filled when
     * the visit has none, because "treatment given" can be a separate entry.
     *
     * @param  array<string, mixed>  $data
     */
    private function writeBackToVisit(Visit $visit, array $data): void
    {
        $changes = [];
        if (filled($data['complaint'] ?? null)) {
            $changes['chief_complaint'] = Str::limit((string) $data['complaint'], 2000, '');
        }
        if (filled($data['diagnosis'] ?? null)) {
            $changes['diagnosis'] = Str::limit((string) $data['diagnosis'], 2000, '');
        }
        if (blank($visit->treatment_given) && filled($data['plan'] ?? null)) {
            $changes['treatment_given'] = Str::limit((string) $data['plan'], 2000, '');
        }
        if ($changes !== []) {
            $visit->forceFill($changes)->save();
        }
    }

    /** Make a final consultation editable again (audited as "reopened"). */
    public function reopen(VisitConsultation $consultation): VisitConsultation
    {
        return DB::transaction(function () use ($consultation) {
            $locked = VisitConsultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isFinal()) {
                throw ValidationException::withMessages(['consultation' => __('This consultation is already a draft.')]);
            }
            $locked->forceFill(['status' => ConsultationStatus::Draft, 'finalized_at' => null, 'finalized_by' => null])->save();

            return $locked;
        });
    }

    /**
     * A template field marked creates_follow_up turns its date into a follow-up through the existing follow-up service (never a second
     * mechanism). Finalizing again after a reopen moves a still-open follow-up instead of creating another.
     */
    private function syncFollowUp(VisitConsultation $consultation, ConsultationTemplate $template, Visit $visit, User $user): ?string
    {
        $key = collect($template->fields())->filter(fn ($f) => ! empty($f['creates_follow_up']))->keys()->first();
        $date = $key !== null ? ($consultation->data[$key] ?? null) : null;
        if ($date === null) {
            return null;
        }
        if (! $user->can('followups.manage')) {
            return 'skipped';
        }

        $existing = $consultation->follow_up_id ? FollowUp::query()->find($consultation->follow_up_id) : null;
        if ($existing !== null) {
            if ($existing->status->isOpen() && $existing->follow_up_date->toDateString() !== $date) {
                $this->followUps->update($existing, ['follow_up_date' => $date, 'reason' => $existing->reason]);

                return 'updated';
            }

            return null;
        }

        $reason = 'Follow-up: '.Str::limit((string) ($consultation->data['diagnosis'] ?? $consultation->data['complaint'] ?? 'after consultation'), 150, '');
        $followUp = $this->followUps->create([
            'patient_id' => $visit->patient_id, 'visit_id' => $visit->id, 'doctor_id' => $visit->doctor_id,
            'branch_id' => $visit->branch_id, 'organization_id' => $visit->organization_id,
            'follow_up_date' => $date, 'reason' => $reason,
        ]);
        $consultation->forceFill(['follow_up_id' => $followUp->id])->saveQuietly();

        return 'created';
    }
}
