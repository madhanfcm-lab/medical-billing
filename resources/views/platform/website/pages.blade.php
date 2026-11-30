@extends('layouts.app')
@section('title', __('Website pages'))
@section('subtitle', __('Edit the wording of every public page, preview it, then publish. Visitors only see published wording.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.settings') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Pages') }}</li>@endsection
@section('actions')<a href="{{ route('platform.website.pages.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New page') }}</a>@endsection

@section('content')
@include('platform.website._nav')
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Address') }}</th><th>{{ __('Status') }}</th><th>{{ __('In menu') }}</th><th>{{ __('Last published') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
        <tbody>
        @foreach ($pages as $p)
            @php $href = $p->isSystem() ? (\App\Marketing\PageSchema::page($p->slug)['route'] ?? null) : null; @endphp
            <tr>
                <td><strong>{{ $p->title }}</strong>@unless ($p->isSystem())<span class="badge text-bg-light border ms-1">{{ __('Custom') }}</span>@endunless
                    @if ($p->hasUnpublishedChanges())<span class="badge bg-warning text-dark ms-1">{{ __('Unpublished changes') }}</span>@endif</td>
                <td class="small text-muted">{{ $p->isSystem() ? ($p->slug === 'home' ? '/' : '/'.($p->slug === 'privacy' ? 'privacy-policy' : ($p->slug === 'terms' ? 'terms-and-conditions' : ($p->slug === 'demo' ? 'request-a-demo' : $p->slug)))) : '/p/'.$p->slug }}</td>
                <td><span class="badge bg-{{ $p->isPublished() ? 'success' : 'secondary' }}">{{ $p->isPublished() ? __('Published') : __('Draft (offline)') }}</span></td>
                <td>{{ $p->show_in_nav ? __('Yes') : '—' }}</td>
                <td class="small">{{ $p->published_at ? format_datetime($p->published_at) : '—' }}</td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('platform.website.pages.preview', $p) }}" target="_blank" rel="noopener">{{ __('Preview') }}</a>
                    <a class="btn btn-sm btn-primary" href="{{ route('platform.website.pages.edit', $p) }}">{{ __('Edit') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div></div>
<p class="text-muted small mt-3">{{ __('Products, FAQ questions and pricing plans are edited under their own tabs. Changes there go live when saved.') }}</p>
@endsection
