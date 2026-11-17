<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use App\Support\CurrentBranch;
use Illuminate\Support\Str;

/**
 * Personal access tokens for the API. The token a client holds is "{id}|{secret}"; only sha256(secret) is stored, so a
 * database leak does not leak working tokens. Drop-in replaceable by Sanctum: same shape, same "Bearer id|secret" header.
 */
class ApiTokenService
{
    /**
     * Why this person may not use the API, or null when they may. Checked at login and again on every request,
     * so deactivating a login, suspending a clinic or removing the permission takes effect at once.
     */
    public function denial(User $user): ?string
    {
        if ($user->is_super_admin || $user->organization_id === null) {
            return 'This login cannot use the API.';
        }
        if (! $user->is_active) {
            return 'Your account has been deactivated. Contact the administrator.';
        }
        if (Organization::query()->whereKey($user->organization_id)->where('is_active', false)->exists()) {
            return "This clinic's account is suspended. Please contact support.";
        }
        if (config('clinic.require_email_verification') && ! $user->hasVerifiedEmail()) {
            return 'Please verify your e-mail address first.';
        }
        if (! $user->can('api.access')) {
            return 'Your role is not allowed to use the API.';
        }

        return null;
    }

    /**
     * @param  list<string>|null  $abilities  null or ['*'] for everything the person may do
     * @return array{0: ApiToken, 1: string} the stored token and the plain "{id}|{secret}" value (shown once)
     */
    public function issue(User $user, string $name, ?array $abilities = null, ?string $ip = null): array
    {
        $this->prune($user);

        $secret = Str::random(40);
        $token = new ApiToken([
            'user_id' => $user->id, 'name' => $name, 'abilities' => $abilities ?: ['*'],
            'expires_at' => now()->addDays(max((int) config('api.token_ttl_days'), 1)), 'created_ip' => $ip,
        ]);
        $token->token = hash('sha256', $secret);
        $token->save();

        $this->audit($user, 'created', $token);

        return [$token, $token->id.'|'.$secret];
    }

    /** The usable token behind a "Bearer {id}|{secret}" value, or null. Constant-time comparison. */
    public function find(?string $plain): ?ApiToken
    {
        if (! $plain || ! str_contains($plain, '|')) {
            return null;
        }
        [$id, $secret] = explode('|', $plain, 2);
        if (! ctype_digit($id) || strlen($id) > 18 || $secret === '' || strlen($secret) > 128) {
            return null;
        }

        $token = ApiToken::query()->find((int) $id);

        return $token && hash_equals($token->token, hash('sha256', $secret)) && $token->isUsable() ? $token : null;
    }

    /** Remember when it was last used (at most once a minute, to keep reads cheap). */
    public function touch(ApiToken $token): void
    {
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            ApiToken::query()->whereKey($token->id)->update(['last_used_at' => now()]);
        }
    }

    public function revoke(ApiToken $token): void
    {
        if ($token->revoked_at === null) {
            $token->forceFill(['revoked_at' => now()])->save();
            $this->audit($token->user, 'revoked', $token);
        }
    }

    /** Sign out of every device. @return int tokens revoked */
    public function revokeAll(User $user): int
    {
        $tokens = ApiToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->get();
        $tokens->each(fn (ApiToken $t) => $this->revoke($t));

        return $tokens->count();
    }

    /** Old revoked and long-expired tokens are dropped, and the oldest live ones go when the person holds too many. */
    private function prune(User $user): void
    {
        ApiToken::query()->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('revoked_at', '<', now()->subDays(7))->orWhere('expires_at', '<', now()->subDays(7)))->delete();

        $limit = max((int) config('api.max_tokens_per_user'), 1);
        $live = ApiToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())->orderBy('id')->get();
        $live->take(max($live->count() - $limit + 1, 0))->each(fn (ApiToken $t) => $this->revoke($t));
    }

    /** One audit line for a token being issued or revoked (never the secret). A login has no branch yet, so the clinic and branch are set by hand. */
    private function audit(User $user, string $event, ApiToken $token): void
    {
        $current = app(CurrentBranch::class);
        $was = $current->resolved();
        if (! $was) {
            $branch = $user->accessibleBranches()->sortBy('id')->first();
            if (! $branch) {
                return;
            }
            $current->set($branch, $branch);
        }

        try {
            ActivityLog::create([
                'user_id' => $user->id, 'event' => $event, 'subject_type' => 'api_token', 'subject_id' => $token->id,
                'subject_label' => mb_substr($token->name, 0, 150), 'description' => "API token {$token->name} {$event}",
                'old_values' => null, 'new_values' => ['abilities' => $token->abilities, 'expires_at' => $token->expires_at?->toDateTimeString()],
                'ip_address' => request()->ip(), 'created_at' => now(),
            ]);
        } finally {
            if (! $was) {
                $current->clear();
            }
        }
    }
}
