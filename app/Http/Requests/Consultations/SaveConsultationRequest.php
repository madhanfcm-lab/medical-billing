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

    protected function prepareForValidation(): void
    {
        $data = $this->input('data');
        $this->merge(['data' => app(ConsultationValidator::class)->prepare($this->template(), is_array($data) ? $data : [])]);
    }

    public function rules(): array
    {
        return ['action' => ['required', 'in:draft,final']] + app(ConsultationValidator::class)->rules($this->template(), $this->isFinal());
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
