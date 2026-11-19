<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\WebsitePhoto;
use App\Support\SiteImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Website → Gallery: the clinic's own photographs. */
class GalleryController extends Controller
{
    public function index(): View
    {
        return view('website-admin.gallery', ['photos' => WebsitePhoto::query()->orderBy('sort_order')->orderByDesc('id')->get(), 'categories' => WebsitePhoto::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'photos' => ['required', 'array', 'max:20'],
            'photos.*' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'category' => ['required', 'in:'.implode(',', array_keys(WebsitePhoto::CATEGORIES))],
        ], [
            'photos.required' => 'Choose at least one photo.',
            'photos.*.image' => 'Every file must be a picture (PNG, JPG or WebP).',
            'photos.*.max' => 'Each photo may be at most 8 MB.',
        ]);

        $next = (int) WebsitePhoto::max('sort_order');
        foreach ($request->file('photos') as $file) {
            WebsitePhoto::create(['path' => SiteImages::store($file, 1800, 'photos'), 'category' => $request->input('category'), 'sort_order' => ++$next, 'is_active' => true]);
        }

        return back()->with('success', count($request->file('photos')).' photo(s) added.');
    }

    public function update(Request $request, WebsitePhoto $photo): RedirectResponse
    {
        $data = $request->validate([
            'caption' => ['nullable', 'string', 'max:160'], 'category' => ['required', 'in:'.implode(',', array_keys(WebsitePhoto::CATEGORIES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $photo->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', __('Photo updated.'));
    }

    public function destroy(WebsitePhoto $photo): RedirectResponse
    {
        SiteImages::delete($photo->path);
        $photo->delete();

        return back()->with('success', __('Photo removed.'));
    }
}
