<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A before-and-after smile shown on the public website (only ever with the patient's written consent). */
class WebsiteCase extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['title', 'treatment', 'before_path', 'after_path', 'note', 'consent_given', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['consent_given' => 'boolean', 'is_active' => 'boolean'];
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_active', true)->where('consent_given', true)->orderBy('sort_order')->orderByDesc('id');
    }
}
