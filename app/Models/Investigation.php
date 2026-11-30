<?php

namespace App\Models;

use App\Enums\InvestigationCategory;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One test in the clinic's investigation catalogue (organization-wide). `service_id` optionally links the EXISTING billing service, which then owns
 * the price, GST and HSN; an entry without a service can be requested but not billed. Never deleted (requests refer to it): it is switched off.
 */
class Investigation extends Model
{
    use Auditable, BelongsToOrganization, TracksUser;

    protected $fillable = ['name', 'category', 'preparation', 'is_active'];

    protected function casts(): array
    {
        return ['category' => InvestigationCategory::class, 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (Investigation $i) => $i->dedupe_key = self::dedupeKey($i->name, $i->category instanceof InvestigationCategory ? $i->category->value : (string) $i->category));
    }

    public static function dedupeKey(?string $name, ?string $category): string
    {
        $norm = fn (?string $v) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $v)));

        return sha1($norm($name).'|'.$norm($category));
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeSearch(Builder $q, string $term): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($term)).'%';

        return $q->where('name', 'like', $like);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
