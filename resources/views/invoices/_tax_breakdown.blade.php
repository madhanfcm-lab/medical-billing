{{-- Tax breakdown of one invoice. Derived at print time from the stored amounts (App\Services\GstBreakdown); nothing is stored or changed. --}}
@php
    $gst = app(\App\Services\GstBreakdown::class)->forInvoice($invoice);
    $inter = $gst['supply'] === \App\Services\GstBreakdown::INTER;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r, 2, '.', ''), '0'), '.') ?: '0';
@endphp
@if ($gst['rows'])
<div class="muted" style="margin-top:12px">Tax breakdown · Place of supply: {{ $gst['place'] ? $gst['place'].' '.$gst['place_name'] : 'not recorded' }} · {{ $inter ? 'Inter-state (IGST)' : 'Intra-state (CGST + SGST)' }}</div>
<table class="items">
    <thead><tr><th>HSN / SAC</th><th class="r">Taxable value</th><th class="r">Rate</th>
        @if ($inter)<th class="r">IGST</th>@else<th class="r">CGST</th><th class="r">SGST</th>@endif
        <th class="r">Total tax</th></tr></thead>
    <tbody>
    @foreach ($gst['rows'] as $r)
        <tr><td>{{ $r['hsn'] ?: '—' }}</td><td class="r">{{ money(from_paise($r['taxable'])) }}</td><td class="r">{{ $pct($r['rate']) }}%</td>
            @if ($inter)<td class="r">{{ money(from_paise($r['igst'])) }}</td>@else<td class="r">{{ money(from_paise($r['cgst'])) }}</td><td class="r">{{ money(from_paise($r['sgst'])) }}</td>@endif
            <td class="r">{{ money(from_paise($r['tax'])) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td><strong>Total</strong></td><td class="r">{{ money(from_paise($gst['taxable'])) }}</td><td></td>
        @if ($inter)<td class="r">{{ money(from_paise($gst['igst'])) }}</td>@else<td class="r">{{ money(from_paise($gst['cgst'])) }}</td><td class="r">{{ money(from_paise($gst['sgst'])) }}</td>@endif
        <td class="r"><strong>{{ money(from_paise($gst['tax'])) }}</strong></td></tr></tfoot>
</table>
<div class="muted" style="font-size:10px">Taxable value is after item and bill discounts. A 0% rate means no GST charged on that line.</div>
@endif
