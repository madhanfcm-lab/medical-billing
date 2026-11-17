<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\CurrentBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Branch extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['name', 'code', 'address', 'phone', 'email', 'is_active', 'photo_path', 'landmark', 'maps_url', 'hours', 'facilities', 'whatsapp', 'show_on_website', 'slug', 'latitude', 'longitude', 'seo_title', 'seo_description', 'about', 'areas'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_website' => 'boolean', 'hours' => 'array', 'facilities' => 'array'];
    }

    /** Every branch has a web address for its own page; made from the name the first time it is saved. */
    protected static function booted(): void
    {
        static::saving(function (Branch $branch) {
            if (blank($branch->slug)) {
                $base = Str::slug($branch->name) ?: 'branch';
                $slug = $base;
                for ($i = 2; static::query()->withoutGlobalScopes()->where('organization_id', $branch->organization_id ?? app(CurrentBranch::class)->organizationWriteId())->where('slug', $slug)->whereKeyNot($branch->id ?? 0)->exists(); $i++) {
                    $slug = $base.'-'.$i;
                }
                $branch->slug = $slug;
            }
        });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** The first branch: where data from before branches existed lives. */
    public static function main(): ?self
    {
        return static::query()->orderBy('id')->first();
    }
}
