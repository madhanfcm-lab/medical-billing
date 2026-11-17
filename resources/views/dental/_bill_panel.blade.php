{{-- Approved procedures that can be billed. Posts to DentalBillingService, which raises a normal invoice through InvoiceService. --}}
<form method="POST" action="{{ route('dental.bill', $patient) }}" class="card mb-3 dental-bill" data-dental-bill>
    @csrf
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong><i class="bi bi-receipt me-1"></i>{{ $title ?? 'Ready to bill' }}</strong>
        <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="billAll{{ $uid ?? '' }}" data-bill-all><label class="form-check-label small" for="billAll{{ $uid ?? '' }}">Select all</label></div>
    </div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th style="width:36px"></th><th>Procedure</th><th>Plan</th><th>Status</th><th class="text-end">Price</th></tr></thead>
        <tbody>
        @foreach ($items as $i)
            @php $net = $i->netPaise(); @endphp
            <tr>
                <td><input class="form-check-input" type="checkbox" name="items[]" value="{{ $i->id }}" data-paise="{{ $net }}" id="bill-{{ $i->id }}{{ $uid ?? '' }}" aria-label="Bill {{ $i->description }}" @disabled($net <= 0)></td>
                <td><label for="bill-{{ $i->id }}{{ $uid ?? '' }}" class="mb-0">{{ $i->description }}</label>@if ($i->teeth)<div class="small text-muted">Tooth {{ implode(', ', $i->teeth) }}</div>@endif</td>
                <td class="small">{{ $i->plan?->title }}</td>
                <td><span class="badge {{ $i->status->badge() }}">{{ $i->status->label() }}</span></td>
                <td class="text-end">{{ money(from_paise($net)) }}@if ($net <= 0)<div class="small text-danger">set a price</div>@elseif (to_paise($i->discount_amount) > 0)<div class="small text-muted">after {{ money($i->discount_amount) }} off</div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="card-footer d-flex flex-wrap align-items-center gap-3">
        <div><label class="form-label small mb-0" for="billDate{{ $uid ?? '' }}">Bill date</label>
            <input type="date" name="invoice_date" id="billDate{{ $uid ?? '' }}" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
        <div class="small text-muted">Selected: <strong data-bill-total>₹0.00</strong> before tax. GST of each service is added on the bill.</div>
        <button class="btn btn-primary ms-auto" data-bill-submit disabled><i class="bi bi-receipt me-1"></i>Create bill</button>
    </div>
</form>
