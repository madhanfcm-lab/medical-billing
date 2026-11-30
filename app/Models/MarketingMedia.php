<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** An image uploaded for the public website. Platform-level; the file is on the public disk under website/. */
class MarketingMedia extends Model
{
    protected $table = 'marketing_media';

    protected $guarded = ['id'];

    public const DISK = 'public';

    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const MAX_KB = 4096;

    public function url(): string
    {
        return route('marketing.media', ['media' => $this->id, 'name' => basename($this->path)]);
    }

    public function absolutePath(): string
    {
        return Storage::disk(self::DISK)->path($this->path);
    }

    public function exists(): bool
    {
        return Storage::disk(self::DISK)->exists($this->path);
    }
}
