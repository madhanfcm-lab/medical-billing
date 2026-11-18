<?php

namespace App\Http\Requests\Therapy;

use App\Models\Patient;
use App\Models\TherapyPlan;
use App\Models\TherapySession;
use App\Services\Consultation\TherapyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Log or correct one therapy session (pain before and after on a 0-10 scale, modalities from the physiotherapy template's list). */
class TherapySessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('plan');
        $patient = $this->route('patient');
        $session = $this->route('session');
        abort_unless($plan instanceof TherapyPlan && $patient instanceof Patient && (int) $plan->patient_id === (int) $patient->id, 404);
        abort_if($session instanceof TherapySession && (int) $session->therapy_plan_id !== (int) $plan->id, 404);

        return $this->user()->can('manage', $plan);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if ($this->user()->hasRole('doctor')) {
            $merge['doctor_id'] = $this->user()->doctorProfile?->id;
        }
        foreach (['exercises', 'notes', 'doctor_id', 'visit_id'] as $field) {
            if ($this->has($field) && trim((string) $this->input($field)) === '') {
                $merge[$field] = null;
            }
        }
        $modalities = $this->input('modalities');
        $merge['modalities'] = is_array($modalities) ? array_values(array_filter($modalities, fn ($m) => is_string($m) && $m !== '')) : [];
        $this->merge($merge);
    }

    public function rules(): array
    {
        $plan = $this->route('plan');

        return [
            'session_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'pain_before' => ['required', 'integer', 'min:0', 'max:10'],
            'pain_after' => ['required', 'integer', 'min:0', 'max:10'],
            'modalities' => ['array', 'max:12'],
            'modalities.*' => ['string', Rule::in(app(TherapyService::class)->modalities())],
            'exercises' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')->whereNull('deleted_at')],
            'visit_id' => ['nullable', 'integer', branch_exists('visits')->where('patient_id', $plan instanceof TherapyPlan ? $plan->patient_id : 0)],
        ];
    }

    public function attributes(): array
    {
        return ['session_date' => 'session date', 'pain_before' => 'pain before', 'pain_after' => 'pain after'];
    }
}
