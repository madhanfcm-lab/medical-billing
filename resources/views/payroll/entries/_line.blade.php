@php $isAdjustment = $l->source === \App\Models\PayrollEntryLine::SOURCE_ADJUSTMENT; @endphp
<tr>
    <td>{{ $l->name }} @if ($isAdjustment)<span class="badge bg-warning-subtle text-warning-emphasis">{{ __('One-off') }}</span>@endif</td>
    <td class="small text-muted">
        @if ($isAdjustment) {{ __('added for this month') }}
        @elseif ($l->calc_type === \App\Enums\PayrollCalcType::PercentOfBasic) {{ __(':v1% of earned basic', ['v1' => rtrim(rtrim((string) $l->rate, '0'), '.')]) }}
        @else {{ __('fixed :v1', ['v1' => money($l->rate)]) }} @endif
    </td>
    <td class="text-end">{{ $l->kind === \App\Enums\PayrollComponentKind::Deduction ? '−' : '' }}{{ money($l->amount) }}</td>
    <td class="text-end">
        @if ($isAdjustment && $entry->status === \App\Enums\PayrollStatus::Draft && auth()->user()->can('payroll.manage'))
            <button type="button" class="btn btn-sm btn-outline-danger js-action" title="{{ __('Remove') }}" data-url="{{ route('payroll.entries.adjustments.destroy', [$entry, $l]) }}" data-method="DELETE" data-title="Remove {{ e($l->name) }}?" data-text="It will be taken off this month's payslip." data-confirm="Yes, remove"><i class="bi bi-trash"></i></button>
        @endif
    </td>
</tr>
