@extends('layouts.app')
@section('title', __('Website change log'))
@section('subtitle', __('Who changed the website, and when. Rows are only ever added.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.settings') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Change log') }}</li>@endsection
@section('content')
@include('platform.website._nav')
<div class="card"><div class="card-body">
    @if ($rows->isEmpty())<p class="text-muted mb-0">{{ __('No changes recorded yet.') }}</p>@else
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('What') }}</th></tr></thead><tbody>
        @foreach ($rows as $r)<tr><td class="text-nowrap small">{{ format_datetime($r->created_at) }}</td><td>{{ $r->user?->name ?? '—' }}</td><td>{{ $r->description }}</td></tr>@endforeach
    </tbody></table></div>{{ $rows->links() }}@endif
</div></div>
@endsection
