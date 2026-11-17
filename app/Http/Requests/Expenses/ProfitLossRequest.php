<?php

namespace App\Http\Requests\Expenses;

use App\Analytics\AnalyticsPeriod;
use App\Http\Requests\ReportRequest;
use Illuminate\Validation\Rule;

/** Filters of the profit and loss page: reuses ReportRequest's branch picker, but needs finance.pnl instead of reports.view. */
class ProfitLossRequest extends ReportRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('finance.pnl');
    }

    public function rules(): array
    {
        $custom = $this->input('preset') === 'custom';

        return [
            'preset' => ['nullable', Rule::in(array_keys(AnalyticsPeriod::PRESETS))],
            'from' => [$custom ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'to' => [$custom ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in(['day', 'month', 'year'])],
        ];
    }

    public function period(): AnalyticsPeriod
    {
        $v = $this->validated();

        return AnalyticsPeriod::resolve($v['preset'] ?? null, $v['from'] ?? null, $v['to'] ?? null);
    }

    public function group(): string
    {
        return $this->validated('group') ?: 'month';
    }
}
