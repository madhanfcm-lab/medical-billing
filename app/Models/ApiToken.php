<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A personal access token (same shape as Sanctum's, so Sanctum can replace it). The secret is never stored, only its hash.
 * Not tenant-scoped on its own: it belongs to a user, and the user belongs to the clinic.
 */
class ApiToken extends Model
{
    protected $guarded = ['id', 'token'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function can(string $ability): bool
    {
        $abilities = $this->abilities ?? ['*'];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
