@extends('layouts.app')
@section('title', __('GST reports'))
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Insights') }}</li>
    <li class="breadcrumb-item active">{{ __('GST reports') }}</li>
@endsection
@section('actions')
    @can('gst.export')
        <a href="{{ route('gst.excel', $query) }}" class="btn btn-success"><i class="bi bi-file-earmark-excel me-1"></i>{{ __('Excel workbook') }}</a>
    @endcan
@endsection

@section('content')
<div class="alert alert-warning small" role="note">
    <i class="bi bi-info-circle me-1"></i>{{ __('These reports are') }} <strong>{{ __('aids for your accountant') }}</strong>{!! __(', built from the invoices saved in this software. They are not a GST return and are not validated against the GST portal. Cancelled invoices are left out. Place of supply is the patient\'s state saved on the invoice; the clinic state is taken from the GSTIN in Settings') !!}
    @if ($clinicState) ({{ \App\Services\GstBreakdown::stateName($clinicState) }}).@else <strong>{{ __('(no valid GSTIN is set, so every invoice is shown as intra-state CGST + SGST)') }}</strong>.@endif
</div>

<form method="GET" class="card mb-3" id="gstFilter"><div class="card-body row g-2 align-items-end">
    @if (($branchSwitcher['branches'] ?? collect())->count() > 1)
        <div class="col-md-2"><label class="form-label small mb-1" for="gstBranch">{{ __('Branch') }}</label>
            <select name="branch" id="gstBranch" class="form-select form-select-sm">
                <option value="all" @selected($branchChoice === 'all')>{{ __('All branches') }}</option>
                @foreach ($branchSwitcher['branches'] as $b)<option value="{{ $b->id }}" @selected($branchChoice === (string) $b->id)>{{ $b->name }}</option>@endforeach
            </select></div>
    @endif
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="gstFy">{{ __('Financial year') }}</label>
        <select name="fy" id="gstFy" class="form-select form-select-sm">
            @foreach ($years as $y)<option value="{{ $y }}" @selected($period->fy === $y)>{{ \App\Services\GstPeriod::fyLabel($y) }}</option>@endforeach
        </select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="gstMonth">{{ __('Month') }}</label>
        <select name="month" id="gstMonth" class="form-select form-select-sm"><option value="">{{ __('Whole year') }}</option>
            @foreach ($months as $n => $label)<option value="{{ $n }}" @selected($period->month === $n)>{{ $label }}</option>@endforeach
        </select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="gstFrom">{{ __('Or from') }}</label>
        <input type="date" name="from" id="gstFrom" value="{{ $period->custom ? $period->from->toDateString() : '' }}" class="form-control form-control-sm @error('from') is-invalid @enderror"><div class="invalid-feedback">{{ $errors->first('from') }}</div></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="gstTo">{{ __('to') }}</label>
        <input type="date" name="to" id="gstTo" value="{{ $period->custom ? $period->to->toDateString() : '' }}" class="form-control form-control-sm @error('to') is-invalid @enderror"><div class="invalid-feedback">{{ $errors->first('to') }}</div></div>
    <div class="col-md-2"><label class="form-label small mb-1" for="gstDoctor">{{ __('Doctor') }}</label>
        <select name="doctor_id" id="gstDoctor" class="form-select form-select-sm"><option value="">{{ __('All doctors') }}</option>
            @foreach ($doctors as $d)<option value="{{ $d->id }}" @selected($doctorId === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    <div class="col-auto"><button class="btn btn-sm btn-primary px-3">{{ __('Apply') }}</button> <a href="{{ route('gst.index') }}" class="btn btn-sm btn-light">{{ __('Reset') }}</a></div>
</div></form>

<div class="mb-3 text-muted">{{ $result->subtitle }}</div>

<div class="row g-3 mb-4">
    @foreach ($result->summary as $f)
        <div class="col-6 col-md-4 col-xl-3"><div class="card stat-card h-100"><div class="card-body py-3">
            <div class="stat-label">{{ $f['label'] }}</div>
            <div class="stat-value">{{ \App\Reports\ReportFormatter::display($f['value'], $f['type']) }}</div>
        </div></div></div>
    @endforeach
</div>

@foreach ($result->sections as $i => $section)
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center gap-2"><span>{{ $section->title }}</span>
            <span class="small text-muted fw-normal">{{ $section->totalRows ?? count($section->rows) }} {{ \Illuminate\Support\Str::plural('row', $section->totalRows ?? count($section->rows)) }}
            @can('gst.export')<a class="btn btn-sm btn-outline-secondary ms-2" href="{{ route('gst.csv', ['section' => $keys[$i]] + $query) }}"><i class="bi bi-filetype-csv me-1"></i>{{ __('CSV') }}</a>@endcan</span></div>
        @if (count($section->rows) === 0)
            <div class="card-body">@include('partials.empty', ['icon' => 'bi-inbox', 'text' => $section->empty])</div>
        @else
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr>
                    @foreach ($section->columns as $c)<th @class(['text-end' => \App\Reports\ReportFormatter::isNumeric($c['type'])])>{{ $c['label'] }}</th>@endforeach
                </tr></thead>
                <tbody>
                @foreach ($section->rows as $row)
                    <tr>@foreach ($section->columns as $c)
                        <td @class(['text-end' => \App\Reports\ReportFormatter::isNumeric($c['type']), 'text-nowrap' => in_array($c['type'], ['date', 'money'])])>{{ \App\Reports\ReportFormatter::display($row[$c['key']] ?? null, $c['type']) }}</td>
                    @endforeach</tr>
                @endforeach
                </tbody>
                @if ($section->totals !== null)
                <tfoot class="table-light fw-semibold"><tr>
                    @foreach ($section->columns as $c)
                        <td @class(['text-end' => \App\Reports\ReportFormatter::isNumeric($c['type'])])>{{ array_key_exists($c['key'], $section->totals) ? \App\Reports\ReportFormatter::display($section->totals[$c['key']], $c['type'] === 'date' ? 'text' : $c['type']) : '' }}</td>
                    @endforeach
                </tr></tfoot>
                @endif
            </table>
        </div>
        @endif
        @if ($section->isTruncated())
            <div class="card-footer small text-muted"><i class="bi bi-info-circle me-1"></i>{{ __('Showing the first :v1 of :v2 rows. Totals cover all rows. Export for the full list.', ['v1' => number_format($limit), 'v2' => number_format($section->totalRows)]) }}</div>
        @endif
    </div>
@endforeach
@endsection
