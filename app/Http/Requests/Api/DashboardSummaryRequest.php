<?php

namespace App\Http\Requests\Api;

use App\Analytics\AnalyticsPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Period and doctor of the financial summary: the same presets and limits as the web analytics screen. Admin only (reports.view). */
class DashboardSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reports.view');
    }

    public function rules(): array
    {
        $custom = $this->input('preset') === 'custom';

        return [
            'preset' => ['nullable', Rule::in(array_keys(AnalyticsPeriod::PRESETS))],
            'from' => [$custom ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'to' => [$custom ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$this->maxTo()],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')],
        ];
    }

    private function maxTo(): string
    {
        try {
            return $this->input('from') ? Carbon::createFromFormat('Y-m-d', (string) $this->input('from'))->addDays(AnalyticsPeriod::MAX_DAYS - 1)->toDateString() : '9999-12-31';
        } catch (\Throwable) {
            return '9999-12-31';
        }
    }

    public function period(): AnalyticsPeriod
    {
        $v = $this->validated();

        return AnalyticsPeriod::resolve($v['preset'] ?? null, $v['from'] ?? null, $v['to'] ?? null);
    }

    public function doctorId(): ?int
    {
        return filled($this->validated('doctor_id')) ? (int) $this->validated('doctor_id') : null;
    }
}
