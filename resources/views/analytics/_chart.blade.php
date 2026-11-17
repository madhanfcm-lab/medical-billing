<div class="{{ $chart['width'] === 'full' ? 'col-12' : 'col-lg-6' }}">
    <div class="card h-100">
        <div class="card-header">{{ $chart['title'] }}</div>
        <div class="card-body">
            @if ($chart['empty'])
                @include('partials.empty', ['icon' => 'bi-bar-chart', 'text' => __('Nothing to chart for these filters.')])
            @else
                <div class="analytics-canvas" role="img" aria-label="{{ $chart['title'] }}"><canvas data-analytics-chart="{{ $chart['key'] }}"></canvas></div>
            @endif
            @if ($chart['note'])<div class="small text-muted mt-2">{{ $chart['note'] }}</div>@endif
        </div>
    </div>
</div>
