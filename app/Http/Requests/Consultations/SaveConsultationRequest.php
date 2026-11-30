<?php

namespace App\Http\Requests\Consultations;

use App\Models\Visit;
use App\Models\VisitConsultation;
use App\Services\Consultation\ConsultationService;
use App\Services\Consultation\ConsultationTemplate;
use App\Services\Consultation\ConsultationValidator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saving a consultation. The rules are not written here: they are built from the template of the specialty in the URL, so every
 * template validates the same way. A draft checks what was typed; "final" also enforces the template's required fields.
 */
class SaveConsultationRequest extends FormRequest
{
    private ?ConsultationTemplate $resolved = null;

    public function template(): ConsultationTemplate
    {
        return $this->resolved ??= app(ConsultationService::class)->templateFor((string) $this->route('specialty')) ?? abort(404);
    }

    public function authorize(): bool
    {
        $visit = $this->route('visit');
        abort_unless($visit instanceof Visit, 404);
        $this->template();   // 404 when the specialty is not available for this clinic

        $consultation = VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', $this->template()->specialty->value)->first()
            ?? (new VisitConsultation)->belongToVisit($visit);
        $consultation->setRelation('visit', $visit);

        return $this->user()->can('manage', $consultation);
    }

    public function isFinal(): bool
    {
        return $this->input('action') === 'final';
    }

    public function rules(): array
    {
        return ['action' => ['required', 'in:draft,final']] + app(ConsultationValidator::class)->rules($this->template(), $this->isFinal()) + [
            // The diagnoses live in rows of their own (not in the template JSON): a code and notes for the primary one, and any additional ones.
            'primary_diagnosis_code' => ['nullable', 'string', 'max:30', 'regex:'.self::CODE],
            'primary_diagnosis_notes' => ['nullable', 'string', 'max:1000'],
            'diagnoses' => ['nullable', 'array', 'max:'.self::MAX_DIAGNOSES],
            'diagnoses.*' => ['array'],
            'diagnoses.*.diagnosis' => ['required', 'string', 'max:255'],
            'diagnoses.*.code' => ['nullable', 'string', 'max:30', 'regex:'.self::CODE],
            'diagnoses.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** Letters, digits, dots, dashes and spaces: enough for ICD-style codes without allowing markup. */
    public const CODE = '/^[A-Za-z0-9.\-\s]*$/';

    public const MAX_DIAGNOSES = 10;

    /** Blank additional rows are dropped before validation, so an empty "add" line never blocks saving. */
    protected function prepareForValidation(): void
    {
        $data = $this->input('data');
        $rows = [];
        foreach (is_array($this->input('diagnoses')) ? $this->input('diagnoses') : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $clean = ['diagnosis' => $this->clean($row['diagnosis'] ?? null), 'code' => $this->clean($row['code'] ?? null), 'notes' => $this->clean($row['notes'] ?? null)];
            if ($clean['diagnosis'] !== null || $clean['code'] !== null || $clean['notes'] !== null) {
                $rows[] = $clean;
            }
        }
        $this->merge([
            'data' => app(ConsultationValidator::class)->prepare($this->template(), is_array($data) ? $data : []),
            'diagnoses' => $rows,
            'primary_diagnosis_code' => $this->clean($this->input('primary_diagnosis_code')),
            'primary_diagnosis_notes' => $this->clean($this->input('primary_diagnosis_notes')),
        ]);
    }

    private function clean(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : null;

        return $v === '' ? null : $v;
    }

    /** @return list<array{diagnosis: string, code: ?string, notes: ?string}> */
    public function additionalDiagnoses(): array
    {
        return array_values(array_map(fn ($r) => ['diagnosis' => (string) $r['diagnosis'], 'code' => $r['code'] ?? null, 'notes' => $r['notes'] ?? null], (array) ($this->validated()['diagnoses'] ?? [])));
    }

    /** @return array{code: ?string, notes: ?string} */
    public function primaryDiagnosis(): array
    {
        return ['code' => $this->validated()['primary_diagnosis_code'] ?? null, 'notes' => $this->validated()['primary_diagnosis_notes'] ?? null];
    }

    public function attributes(): array
    {
        return app(ConsultationValidator::class)->attributes($this->template());
    }

    /** The validated values, cleaned and typed, ready to store. @return array<string, mixed> */
    public function consultationData(): array
    {
        return app(ConsultationValidator::class)->normalize($this->template(), (array) ($this->validated()['data'] ?? []));
    }
}
