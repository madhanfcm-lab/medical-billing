{{-- Read-only list of the consultation's saved diagnoses (reading page and print). Params: $consultation, optional $print. --}}
@php
    $print = $print ?? false;
    $dx = $consultation->exists ? $consultation->diagnoses()->get() : collect();
    $listed = $dx->filter(fn ($d) => ! $d->is_primary || filled($d->code) || filled($d->notes) || $dx->count() > 1);
@endphp
@if ($dx->count() > 1 || $dx->contains(fn ($d) => filled($d->code) || filled($d->notes)))
    @if ($print)
        <h3 class="cons-h">{{ __('Diagnoses') }}</h3>
        <table class="items"><thead><tr><th>#</th><th>{{ __('Diagnosis') }}</th><th>{{ __('Code') }}</th><th>{{ __('Notes') }}</th></tr></thead><tbody>
            @foreach ($dx as $i => $d)<tr><td>{{ $i + 1 }}</td><td>{{ $d->diagnosis }}@if ($d->is_primary) <em>({{ __('primary') }})</em>@endif</td><td>{{ $d->code ?: '—' }}</td><td>{{ $d->notes ?: '—' }}</td></tr>@endforeach
        </tbody></table>
    @else
        <div class="card mb-3"><div class="card-header">{{ __('Diagnoses') }}</div><div class="card-body">
            @foreach ($dx as $d)
                <div class="@unless ($loop->last) pb-2 mb-2 border-bottom @endunless">
                    <span class="fw-semibold">{{ $d->diagnosis }}</span>@if ($d->is_primary) <span class="badge text-bg-light border">{{ __('Primary') }}</span>@endif @if ($d->code)<span class="badge bg-secondary ms-1">{{ $d->code }}</span>@endif
                    @if ($d->notes)<div class="small text-muted">{{ $d->notes }}</div>@endif
                </div>
            @endforeach
        </div></div>
    @endif
@endif
