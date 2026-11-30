<?php

namespace App\Models;

use App\Marketing\PageSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/**
 * One public page. "content" is what visitors see; "draft" holds unpublished edits (null when there are none). The wording of a
 * built-in page falls back to App\Marketing\PageSchema, so a page always renders. Platform-level, no tenant scope.
 */
class MarketingPage extends Model
{
    protected $guarded = ['id'];

    /** Show the draft instead of the published wording (the signed-in owner's preview). */
    public bool $previewing = false;

    protected function casts(): array
    {
        return ['content' => 'array', 'draft' => 'array', 'show_in_nav' => 'boolean', 'noindex' => 'boolean', 'published_at' => 'datetime'];
    }

    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(MarketingMedia::class, 'og_image_id');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isSystem(): bool
    {
        return $this->kind === 'system';
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->draft !== null && $this->draft !== ($this->content ?? []);
    }

    /** @return array<string, string> wording in effect: defaults, then published, then (when previewing) the draft */
    public function effective(): array
    {
        $base = $this->isSystem() ? PageSchema::defaults($this->slug) : [];
        $stored = $this->previewing && $this->draft !== null ? $this->draft : ($this->content ?? []);

        return array_merge($base, array_filter((array) $stored, fn ($v) => $v !== null));
    }

    public function t(string $key, string $default = ''): string
    {
        return trim((string) ($this->effective()[$key] ?? $default));
    }

    /** A line of text with *emphasised* words turned into <em>, everything else escaped. */
    public function em(string $key): HtmlString
    {
        $safe = e($this->t($key));

        return new HtmlString(preg_replace('/\*([^*]+)\*/u', '<em>$1</em>', $safe) ?? $safe);
    }

    /** The chosen library picture for a "media" field, or null. */
    public function image(string $key): ?MarketingMedia
    {
        $id = (int) $this->t($key);

        return $id > 0 ? MarketingMedia::query()->find($id) : null;
    }

    /** @return list<string> */
    public function lines(string $key): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $this->t($key)) ?: []), fn ($l) => $l !== ''));
    }

    /** @return list<list<string>> each line split on " | " and trimmed */
    public function rows(string $key): array
    {
        return array_map(fn ($line) => array_map('trim', explode('|', $line)), $this->lines($key));
    }

    public static function slugged(string $slug): ?self
    {
        return static::query()->where('slug', $slug)->first();
    }
}
