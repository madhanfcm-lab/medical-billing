{{-- The consultation panel of a visit (included once by visits/show). Shows one row per specialty the clinic has with a template. Needs $visit. --}}
@php $consultationRows = app(\App\Services\Consultation\ConsultationService::class)->panel($visit, auth()->user()); @endphp
@if (auth()->user()->can('consultations.view'))
<div class="card mb-3 consultation-panel" id="consultation-panel">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>{{ __('Consultation') }}</span>
        @if (\Illuminate\Support\Facades\Route::has('therapy.plans.index') && app(\App\Services\SpecialtyService::class)->allowsCurrent(\App\Enums\Specialty::Physiotherapy))
            <a href="{{ route('therapy.plans.index') }}" class="small">{{ __('Therapy plans') }}</a>
        @endif
    </div>
    <div class="card-body">
        @forelse ($consultationRows as $row)
            @php
                $c = $row['consultation'];
                $key = $row['specialty']->value;
            @endphp
            <div class="consultation-panel-row d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 @unless ($loop->last) border-bottom @endunless">
                <div>
                    <div class="fw-semibold">{{ $row['template']->title() }}</div>
                    <div class="small text-muted">
                        {{ __($row['template']->level()) }}
                        @if ($c) · <span class="badge {{ $c->status->badge() }}">{{ $c->status->label() }}</span> · {{ __('updated :v1', ['v1' => format_date($c->updated_at)]) }}@endif
                    </div>
                </div>
                <div class="d-flex gap-2">
                    @if ($c)
                        <a href="{{ route('consultations.print', [$visit, $key]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="{{ __('Print') }}"><i class="bi bi-printer"></i></a>
                        <a href="{{ route('consultations.show', [$visit, $key]) }}" class="btn btn-sm btn-outline-primary">{{ $row['can_manage'] && ! $c->isFinal() ? __('Continue') : __('Open') }}</a>
                    @elseif ($row['can_manage'])
                        <a href="{{ route('consultations.show', [$visit, $key]) }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('Start') }}</a>
                    @else
                        <span class="small text-muted">{{ __('Not started') }}</span>
                    @endif
                </div>
            </div>
        @empty
            @include('partials.empty', ['icon' => 'bi-clipboard2-heart', 'text' => __('No consultation template is available for this visit. The platform administrator enables specialties for the clinic.')])
        @endforelse
    </div>
</div>
@endif
