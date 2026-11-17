<?php

namespace App\Http\Controllers;

use App\Support\SiteImages;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Serves the website's uploaded pictures (public on purpose: the website shows them). */
class SiteMediaController extends Controller
{
    public function __invoke(string $file): BinaryFileResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]+(-\d{3,4})?\.(webp|jpe?g|png|gif)$/', $file) === 1, 404);
        $path = SiteImages::FOLDER.'/'.$file;
        abort_unless(Storage::disk('public')->exists($path), 404);

        return response()->file(Storage::disk('public')->path($path), ['Cache-Control' => 'public, max-age=2592000']);
    }
}
