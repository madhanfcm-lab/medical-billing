<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A photograph of the clinic, team or work, shown in the website gallery. */
class WebsitePhoto extends Model
{
    use BelongsToOrganization;

    public const CATEGORIES = ['clinic' => 'Our clinic', 'team' => 'Our team', 'treatment' => 'Treatments', 'smile' => 'Smiles'];

    protected $fillable = ['path', 'caption', 'category', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
