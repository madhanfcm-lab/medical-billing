{{-- Tax breakdown of one invoice. Derived at print time from the stored amounts (App\Services\GstBreakdown); nothing is stored or changed. --}}
@php
    $gst = app(\App\Services\GstBreakdown::class)->forInvoice($invoice);
    $inter = $gst['supply'] === \App\Services\GstBreakdown::INTER;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r, 2, '.', ''), '0'), '.') ?: '0';
@endphp
@if ($gst['rows'])
<div class="muted" style="margin-top:12px">{{ __('Tax breakdown · Place of supply: :v1 · :v2', ['v1' => $gst['place'] ? $gst['place'].' '.$gst['place_name'] : 'not recorded', 'v2' => $inter ? __('Inter-state (IGST)') : __('Intra-state (CGST + SGST)')]) }}</div>
<table class="items">
    <thead><tr><th>{{ __('HSN / SAC') }}</th><th class="r">{{ __('Taxable value') }}</th><th class="r">{{ __('Rate') }}</th>
        @if ($inter)<th class="r">{{ __('IGST') }}</th>@else<th class="r">{{ __('CGST') }}</th><th class="r">{{ __('SGST') }}</th>@endif
        <th class="r">{{ __('Total tax') }}</th></tr></thead>
    <tbody>
    @foreach ($gst['rows'] as $r)
        <tr><td>{{ $r['hsn'] ?: '—' }}</td><td class="r">{{ money(from_paise($r['taxable'])) }}</td><td class="r">{{ $pct($r['rate']) }}%</td>
            @if ($inter)<td class="r">{{ money(from_paise($r['igst'])) }}</td>@else<td class="r">{{ money(from_paise($r['cgst'])) }}</td><td class="r">{{ money(from_paise($r['sgst'])) }}</td>@endif
            <td class="r">{{ money(from_paise($r['tax'])) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td><strong>{{ __('Total') }}</strong></td><td class="r">{{ money(from_paise($gst['taxable'])) }}</td><td></td>
        @if ($inter)<td class="r">{{ money(from_paise($gst['igst'])) }}</td>@else<td class="r">{{ money(from_paise($gst['cgst'])) }}</td><td class="r">{{ money(from_paise($gst['sgst'])) }}</td>@endif
        <td class="r"><strong>{{ money(from_paise($gst['tax'])) }}</strong></td></tr></tfoot>
</table>
<div class="muted" style="font-size:10px">{{ __('Taxable value is after item and bill discounts. A 0% rate means no GST charged on that line.') }}</div>
@endif
