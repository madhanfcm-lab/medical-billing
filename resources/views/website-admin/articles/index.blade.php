@extends('layouts.app')
@section('title', __('Website articles'))
@section('subtitle', __('Helpful dental advice. Good articles bring people searching Google to your website.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Articles') }}</li>@endsection
@section('actions')<a href="{{ route('website.articles.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New article') }}</a>@endsection

@section('content')
@include('website-admin._tabs')
@if ($articles->isEmpty())
    <div class="card"><div class="card-body text-center py-5"><i class="bi bi-journal-text fs-1 text-muted"></i><h5 class="mt-2">{{ __('No articles yet') }}</h5>
        <p class="text-muted mb-3">{!! __('Write about what patients ask: toothache, braces, implants, children\'s teeth. Until you do, the website shows no blog.') !!}</p>
        <a href="{{ route('website.articles.create') }}" class="btn btn-primary">{{ __('Write the first article') }}</a></div></div>
@else
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>{{ __('Article') }}</th><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead><tbody>
        @foreach ($articles as $a)
            <tr><td><a href="{{ route('website.articles.edit', $a) }}" class="fw-semibold">{{ $a->title }}</a><div class="small text-muted">{{ __('/blog/:v1', ['v1' => $a->slug]) }}</div></td>
                <td>{{ format_date($a->published_at) }}</td>
                <td>@if ($a->is_published && $a->published_at <= now())<span class="badge bg-success">{{ __('Live') }}</span>@elseif ($a->is_published)<span class="badge bg-info">{{ __('Scheduled') }}</span>@else<span class="badge bg-secondary">{{ __('Draft') }}</span>@endif</td>
                <td class="text-end text-nowrap"><a href="{{ route('website.articles.edit', $a) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                    <form method="POST" action="{{ route('website.articles.destroy', $a) }}" class="d-inline" onsubmit="return confirm('Remove this article?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
        @endforeach</tbody></table></div></div>
@endif
@endsection
