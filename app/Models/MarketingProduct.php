<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A product shown on the website. Platform-level, no tenant scope. */
class MarketingProduct extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['features' => 'array', 'modules' => 'array', 'benefits' => 'array', 'workflow' => 'array', 'published' => 'boolean'];
    }

    public function isLive(): bool
    {
        return $this->status === 'live';
    }

    public function scopeShown($q)
    {
        // Only products that exist are shown publicly: an "upcoming" product is kept in the editor but never published.
        return $q->where('published', true)->where('status', 'live')->orderBy('sort')->orderBy('id');
    }
}
