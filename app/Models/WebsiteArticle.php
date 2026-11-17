<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A dental health article on the public website. */
class WebsiteArticle extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['slug', 'title', 'excerpt', 'body', 'image_path', 'author', 'published_at', 'is_published', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'is_published' => 'boolean'];
    }

    /** Live on the website: switched on and dated today or earlier. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_published', true)->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function getReadingMinutesAttribute(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags((string) $this->body)) / 200));
    }
}
