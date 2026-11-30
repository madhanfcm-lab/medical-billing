{{-- First-run checklist for a clinic admin. Self-guarding: renders nothing unless the signed-in person is a clinic admin of a configured clinic whose setup is incomplete. Included by the dashboard. --}}
@php $guide = app(\App\Services\SetupGuideService::class)->forUser(auth()->user()); @endphp
@if ($guide)
    <div class="card mb-4 setup-guide" id="setup-guide">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1"><i class="bi bi-rocket-takeoff me-2"></i>{{ __('Set up your clinic') }}</h2>
                    <p class="text-muted small mb-0">{{ __(':v1 of :v2 steps done. Each step opens the real screen.', ['v1' => $guide['done'], 'v2' => $guide['total']]) }}</p>
                </div>
                <div class="progress flex-grow-1" style="max-width:220px;height:8px" role="progressbar" aria-valuenow="{{ $guide['done'] }}" aria-valuemin="0" aria-valuemax="{{ $guide['total'] }}" aria-label="{{ __('Setup progress') }}"><div class="progress-bar" style="width: {{ round($guide['done'] / $guide['total'] * 100) }}%"></div></div>
            </div>
            <ul class="list-unstyled row g-2 mb-0">
                @foreach ($guide['items'] as $i)
                    <li class="col-md-6 col-xl-4">
                        <div class="border rounded p-2 h-100 d-flex flex-column">
                            <a href="{{ $i['url'] }}" class="d-flex gap-2 align-items-start text-decoration-none flex-grow-1 {{ $i['done'] ? 'text-muted' : '' }}" data-setup-item="{{ $i['key'] }}" data-done="{{ $i['done'] ? '1' : '0' }}">
                                <i class="bi {{ $i['done'] ? 'bi-check-circle-fill text-success' : 'bi-circle' }} mt-1" aria-hidden="true"></i>
                                <span><span class="fw-semibold d-block">{{ __($i['label']) }}@if ($i['optional']) <span class="badge bg-light text-muted border fw-normal">{{ __('Optional') }}</span>@endif<span class="visually-hidden"> {{ $i['done'] ? __('(done)') : __('(to do)') }}</span></span><span class="small text-muted">{{ __($i['hint']) }}</span></span>
                            </a>
                            @if ($i['optional'] && ! $i['done'])
                                <form method="POST" action="{{ route('setup-guide.skip', $i['key']) }}" class="text-end mt-1">@csrf<button class="btn btn-link btn-sm p-0 text-muted">{{ __('Not needed') }}</button></form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
