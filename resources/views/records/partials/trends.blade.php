{{-- Measurements over time, read from final consultations. Numbers only: no normal ranges and no "abnormal" flags. --}}
<p class="small text-muted">{{ __('Values written in finished consultations, oldest to newest. Shown as recorded: the doctor reads and judges them.') }}</p>
<div class="row g-3">
@foreach ($trends as $m)
    @php
        $chartLabels = array_column($m['points'], 'shown');
        $chartSeries = [];
        foreach ($m['labels'] as $li => $lname) { $chartSeries[] = ['label' => __($lname), 'data' => array_column(array_column($m['points'], 'values'), $li)]; }
    @endphp
    <div class="col-12 col-xl-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center gap-2">
                <span>{{ __($m['label']) }}@if ($m['unit']) <span class="text-muted small">({{ $m['unit'] }})</span>@endif</span>
                <span class="text-end"><strong>{{ $m['latest']['text'] }}</strong>
                    @if ($m['change'])<span class="small text-muted ms-1">@if ($m['change']['direction'] === 'up')<i class="bi bi-arrow-up-right"></i>@elseif ($m['change']['direction'] === 'down')<i class="bi bi-arrow-down-right"></i>@else<i class="bi bi-arrow-right"></i>@endif {{ $m['change']['delta'] > 0 ? '+' : '' }}{{ $m['change']['delta'] }}</span>@endif</span>
            </div>
            <div class="card-body">
                @if (count($m['points']) > 1)<div style="height:160px"><canvas class="trend-chart" data-labels='{{ json_encode($chartLabels) }}' data-series='{{ json_encode($chartSeries) }}'></canvas></div>@endif
                <div class="table-responsive mt-2" style="max-height:180px;overflow:auto"><table class="table table-sm mb-0">
                    <tbody>@foreach (array_reverse($m['points']) as $p)
                        <tr><td class="text-muted small" style="width:110px">{{ $p['shown'] }}</td><td><strong>{{ $p['text'] }}</strong>@if ($p['note']) <span class="small text-muted">· {{ __(ucfirst(str_replace('_', ' ', $p['note']))) }}</span>@endif</td>
                            <td class="text-end small"><a href="{{ route('visits.show', $p['visit_id']) }}">{{ __('Visit') }}</a></td></tr>
                    @endforeach</tbody></table></div>
            </div>
        </div>
    </div>
@endforeach
</div>
<script>
(function () {
    var drawn = false;
    function draw() {
        if (drawn || !window.Chart) { return; }
        var pane = document.getElementById('rec-trends'); if (!pane || !pane.classList.contains('active')) { return; }
        drawn = true;
        pane.querySelectorAll('canvas.trend-chart').forEach(function (c) {
            var cs = getComputedStyle(document.documentElement), colours = [cs.getPropertyValue('--chart-1').trim() || '#0d9488', '#c2410c'];
            new Chart(c, { type: 'line', data: { labels: JSON.parse(c.dataset.labels), datasets: JSON.parse(c.dataset.series).map(function (s, i) { return { label: s.label, data: s.data, borderColor: colours[i % 2], backgroundColor: colours[i % 2], tension: .25, pointRadius: 3, spanGaps: true }; }) },
                options: { maintainAspectRatio: false, plugins: { legend: { display: JSON.parse(c.dataset.series).length > 1 } }, scales: { y: { beginAtZero: false } } } });
        });
    }
    document.addEventListener('shown.bs.tab', draw); document.addEventListener('DOMContentLoaded', draw);
})();
</script>
