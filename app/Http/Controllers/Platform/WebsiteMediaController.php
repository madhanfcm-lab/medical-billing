<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\MarketingMedia;
use App\Models\MarketingPage;
use App\Models\MarketingSetting;
use App\Models\PlatformActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The website's image library: logo, favicon, hero and product pictures, banners. Raster images only (no SVG: it can carry script). */
class WebsiteMediaController extends Controller
{
    public function index(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.media', ['items' => MarketingMedia::query()->latest('id')->paginate(24)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate($request);
        $request->validate([
            'file' => ['required', 'file', 'mimetypes:'.implode(',', array_keys(MarketingMedia::MIMES)), 'mimes:jpg,jpeg,png,webp', 'max:'.MarketingMedia::MAX_KB, 'dimensions:min_width=16,min_height=16,max_width=6000,max_height=6000'],
            'title' => ['nullable', 'string', 'max:150'],
            'alt' => ['nullable', 'string', 'max:255'],
        ], ['file.max' => __('The image must be 4 MB or smaller.'), 'file.mimes' => __('Upload a JPG, PNG or WebP image.'), 'file.mimetypes' => __('Upload a JPG, PNG or WebP image.')]);

        $file = $request->file('file');
        $mime = $file->getMimeType();
        $ext = MarketingMedia::MIMES[$mime] ?? null;
        abort_unless($ext, 422);
        [$w, $h] = array_pad((array) @getimagesize($file->getRealPath()), 2, null);
        // The stored name is random: the visitor-supplied name is never used on disk.
        $path = $file->storeAs('website', Str::random(32).'.'.$ext, MarketingMedia::DISK);

        $media = MarketingMedia::query()->create([
            'title' => $request->input('title') ?: Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 140, ''),
            'alt' => $request->input('alt'), 'path' => $path, 'mime' => $mime, 'size' => $file->getSize(), 'width' => $w, 'height' => $h, 'uploaded_by' => $request->user()->id,
        ]);
        PlatformActivity::record('website.media.uploaded', 'Uploaded image '.$media->title);

        return back()->with('success', __('Image uploaded.'));
    }

    public function update(Request $request, MarketingMedia $media): RedirectResponse
    {
        $this->gate($request);
        $data = $request->validate(['title' => ['required', 'string', 'max:150'], 'alt' => ['nullable', 'string', 'max:255']]);
        $media->update($data);
        PlatformActivity::record('website.media.updated', 'Edited image details of '.$media->title);

        return back()->with('success', __('Image details saved.'));
    }

    public function destroy(Request $request, MarketingMedia $media): RedirectResponse
    {
        $this->gate($request);
        $inUse = MarketingPage::query()->where('og_image_id', $media->id)->exists()
            || MarketingSetting::query()->whereIn('key', ['brand.logo_media', 'brand.favicon_media'])->where('value', (string) $media->id)->exists();
        if ($inUse) {
            return back()->withErrors(['media' => __('This image is in use (logo, favicon or a page share image). Choose another image there first.')]);
        }
        Storage::disk(MarketingMedia::DISK)->delete($media->path);
        $title = $media->title;
        $media->delete();
        PlatformActivity::record('website.media.deleted', 'Deleted image '.$title);

        return back()->with('success', __('Image deleted.'));
    }

    private function gate(Request $request): void
    {
        abort_unless($request->user()->can('platform'), 403);
    }
}
