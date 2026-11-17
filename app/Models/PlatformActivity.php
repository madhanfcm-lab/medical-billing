<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing the platform owner did. Rows are only ever inserted. */
class PlatformActivity extends Model
{
    protected $table = 'platform_activity';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @param  array<string, mixed>|null  $old @param  array<string, mixed>|null  $new */
    public static function record(string $event, string $description, ?Organization $org = null, ?array $old = null, ?array $new = null): self
    {
        return static::create([
            'user_id' => auth()->id(), 'organization_id' => $org?->id, 'event' => $event, 'description' => mb_substr($description, 0, 255),
            'old_values' => $old, 'new_values' => $new,
        ]);
    }
}
