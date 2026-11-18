<?php

namespace App\Http\Requests\Therapy;

use App\Enums\Specialty;
use App\Models\Patient;
use App\Models\TherapyPlan;
use App\Services\Consultation\ConsultationTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or change a therapy plan (a plan for one patient: planned sessions, goals, region). */
class TherapyPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('plan');
        $patient = $this->route('patient');
        abort_unless($patient instanceof Patient, 404);
        if ($plan instanceof TherapyPlan) {
            abort_unless((int) $plan->patient_id === (int) $patient->id, 404);
        } else {
            $plan = (new TherapyPlan)->belongToPatient($patient);
        }

        return $this->user()->can('manage', $plan);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        // A doctor works under their own profile.
        if ($this->user()->hasRole('doctor')) {
            $merge['doctor_id'] = $this->user()->doctorProfile?->id;
        }
        foreach (['body_region', 'diagnosis', 'goals', 'doctor_id', 'visit_id'] as $field) {
            if ($this->has($field) && trim((string) $this->input($field)) === '') {
                $merge[$field] = null;
            }
        }
        $this->merge($merge);
    }

    public function rules(): array
    {
        $patient = $this->route('patient');
        $regions = array_keys((array) (app(ConsultationTemplates::class)->for(Specialty::Physiotherapy)->field('body_region')['options'] ?? []));

        return [
            'title' => ['required', 'string', 'max:150'],
            'body_region' => ['nullable', Rule::in(array_map('strval', $regions))],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'goals' => ['nullable', 'string', 'max:3000'],
            'planned_sessions' => ['required', 'integer', 'min:1', 'max:200'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')->whereNull('deleted_at')],
            'visit_id' => ['nullable', 'integer', branch_exists('visits')->where('patient_id', $patient instanceof Patient ? $patient->id : 0)],
        ];
    }

    public function attributes(): array
    {
        return ['planned_sessions' => 'planned sessions', 'start_date' => 'start date', 'body_region' => 'body region'];
    }
}
