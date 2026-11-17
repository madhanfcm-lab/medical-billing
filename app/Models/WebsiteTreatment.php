<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One treatment page on the public website. */
class WebsiteTreatment extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['slug', 'title', 'icon', 'tag', 'category', 'summary', 'body', 'benefits', 'image_path', 'sort_order', 'is_active', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return ['benefits' => 'array', 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public const CATEGORIES = ['General', 'Cosmetic', 'Restorative', 'Orthodontics', 'Kids', 'Emergency'];

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('title');
    }
}
