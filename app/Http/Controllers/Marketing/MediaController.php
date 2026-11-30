<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\MarketingMedia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Serves one website image. Only files recorded in the media library are served (never a path from the request). */
class MediaController extends Controller
{
    public function show(int $media, string $name): BinaryFileResponse
    {
        $file = MarketingMedia::query()->findOrFail($media);
        abort_unless($file->exists() && in_array($file->mime, array_keys(MarketingMedia::MIMES), true), 404);

        return response()->file($file->absolutePath(), [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'none'",
        ]);
    }
}
