<?php

namespace App\Http\Requests\Analytics;

use App\Analytics\AnalyticsPeriod;
use App\Http\Requests\ReportRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Filters of the financial dashboard. Reuses ReportRequest for the permission (reports.view) and for the branch picker,
 * which only accepts branches the signed-in person may work in.
 */
class AnalyticsFilterRequest extends ReportRequest
{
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
        $from = $this->input('from');
        try {
            return $from ? Carbon::parse($from)->addDays(AnalyticsPeriod::MAX_DAYS - 1)->toDateString() : '9999-12-31';
        } catch (\Throwable) {
            return '9999-12-31';
        }
    }

    public function messages(): array
    {
        return parent::messages() + [
            'from.required' => __('Choose a "from" date for a custom range.'),
            'to.required' => __('Choose a "to" date for a custom range.'),
            'to.before_or_equal' => 'A custom range can cover at most '.AnalyticsPeriod::MAX_DAYS.' days.',
        ];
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
