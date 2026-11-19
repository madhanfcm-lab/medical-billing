<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures for the public website. Uploads are shrunk and saved as WebP in a few sizes, so a phone loads a small file and a
 * 6 MB camera photo never slows the page, and are served by the app itself (/site-media/…), so no storage symlink is needed.
 */
class SiteImages
{
    public const FOLDER = 'website';

    /** Smaller copies made next to the main picture (widths in pixels), used for the page's srcset. */
    public const SIZES = [480, 960];

    /** The largest picture accepted, checked before it is decoded (a small file can unpack to a huge bitmap). */
    public const MAX_SIDE = 6000;

    public const MAX_PIXELS = 24_000_000;

    /**
     * Save an upload (longest side at most $max px) and return its path on the public disk.
     *
     * @throws ValidationException (on $field) when the file is not a picture we can read or is too large in pixels
     */
    public static function store(UploadedFile $file, int $max = 1800, string $field = 'image'): string
    {
        $name = Str::random(24);
        $info = @getimagesize($file->getRealPath());
        if ($info === false) {
            throw ValidationException::withMessages([$field => __('This file could not be read as a picture. Please upload a PNG, JPG or WebP image.')]);
        }
        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$field => __('This picture is too large in pixels (at most :side px on a side). Please resize it and try again.', ['side' => self::MAX_SIDE])]);
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([$field => __('This file could not be read as a picture. Please upload a PNG, JPG or WebP image.')]);
        }

        $source = self::upright($source, $file->getRealPath());
        [$w, $h] = [imagesx($source), imagesy($source)];
        $path = self::FOLDER.'/'.$name.'.webp';

        Storage::disk('public')->put($path, self::encode($source, min(1, $max / max($w, $h))));
        foreach (self::SIZES as $width) {
            if ($width < min($w, $max) * 0.9) {   // only a smaller copy when it is clearly smaller than the main one
                Storage::disk('public')->put(self::variant($path, $width), self::encode($source, $width / max($w, $h)));
            }
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path && str_starts_with($path, self::FOLDER.'/')) {
            Storage::disk('public')->delete($path);
            foreach (self::SIZES as $width) {
                Storage::disk('public')->delete(self::variant($path, $width));
            }
        }
    }

    /** The web address of an uploaded picture, or null. */
    public static function url(?string $path): ?string
    {
        if ($path && str_starts_with($path, 'images/')) {
            return is_file(public_path($path)) ? asset($path) : null;   // a picture shipped with the app (public/images/…); null if the file is gone
        }
        if (! $path || ! str_starts_with($path, self::FOLDER.'/')) {
            return null;
        }

        return route('site.media', ['file' => basename($path), 'v' => substr(md5($path), 0, 6)]);
    }

    /** `srcset` text for an uploaded picture, listing the sizes that really exist, or null when there is only the one. */
    public static function srcset(?string $path, ?int $mainWidth = null): ?string
    {
        if (! $path || ! str_starts_with($path, self::FOLDER.'/')) {
            return null;
        }
        $parts = [];
        foreach (self::SIZES as $width) {
            if (Storage::disk('public')->exists(self::variant($path, $width))) {
                $parts[] = self::url(self::variant($path, $width)).' '.$width.'w';
            }
        }
        if (! $parts) {
            return null;
        }
        $main = $mainWidth ?? (@getimagesizefromstring((string) Storage::disk('public')->get($path))[0] ?? 1800);

        return implode(', ', $parts).', '.self::url($path).' '.$main.'w';
    }

    /** website/abc.webp → website/abc-480.webp */
    private static function variant(string $path, int $width): string
    {
        return preg_replace('/\.webp$/', '-'.$width.'.webp', $path);
    }

    private static function encode(\GdImage $source, float $scale): string
    {
        $target = imagecreatetruecolor(max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale)));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), imagesx($source), imagesy($source));

        ob_start();
        imagewebp($target, null, 80);

        return (string) ob_get_clean();
    }

    /** Phones store the picture sideways and add a note saying so: turn it the right way up. */
    private static function upright(\GdImage $image, string $file): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = @exif_read_data($file)['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
