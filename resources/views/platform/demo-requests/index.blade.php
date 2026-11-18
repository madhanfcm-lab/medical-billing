@extends('layouts.app')
@section('title', __('Demo requests'))
@section('subtitle', __('People who asked for a demo on the product website, newest first.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Demo requests') }}</li>
@endsection

@section('content')
<div class="card"><div class="card-body">
    @if ($requests->isEmpty())
        <p class="text-muted mb-0">{{ __('No demo requests yet.') }}</p>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100">
                <thead><tr>
                    <th>{{ __('Received') }}</th><th>{{ __('Name') }}</th><th>{{ __('Clinic') }}</th><th>{{ __('Contact') }}</th>
                    <th>{{ __('Specialty') }}</th><th class="text-end">{{ __('Branches') }}</th><th>{{ __('Message') }}</th><th>{{ __('Notified') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($requests as $r)
                    <tr>
                        <td class="text-nowrap">{{ format_datetime($r->created_at) }}</td>
                        <td>{{ $r->name }}</td>
                        <td>{{ $r->clinic_name }}</td>
                        <td><a href="mailto:{{ $r->email }}">{{ $r->email }}</a>@if ($r->phone)<br><span class="text-muted">{{ $r->phone }}</span>@endif</td>
                        <td>{{ $r->specialty ? config('specialties.registry.'.$r->specialty.'.label', $r->specialty) : '—' }}</td>
                        <td class="text-end">{{ $r->branches ?? '—' }}</td>
                        <td style="min-width:14rem;white-space:pre-line">{{ $r->message ?: '—' }}</td>
                        <td>@if ($r->notified_at)<span class="badge bg-success">{{ __('E-mailed') }}</span>@else<span class="badge bg-secondary">{{ __('Saved only') }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    @endif
</div></div>
@endsection
