<?php

namespace App\PaisaPilot\Services;

use App\PaisaPilot\Support\PpException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One token per device. Only sha256(secret) is stored, so a database leak gives no working token. */
class Tokens
{
    /** @return array{token: string, expiresAt: string} */
    public function issue(int $userId, object $device): array
    {
        return DB::transaction(function () use ($userId, $device) {
            DB::table('pp_users')->where('id', $userId)->lockForUpdate()->first();

            $existing = DB::table('pp_devices')->where('user_id', $userId)->where('device_uuid', $device->uuid)->first();
            $active = DB::table('pp_tokens')->where('user_id', $userId)->whereNull('revoked_at')->where('expires_at', '>', now())
                ->when($existing, fn ($q) => $q->where('device_id', '!=', $existing->id))->distinct()->count('device_id');
            if ($active >= (int) config('paisapilot.max_devices')) {
                throw new PpException(409, 'device_limit', 'This account is signed in on too many devices. Sign out of one first, or use a recovery code.');
            }

            $values = ['name' => $device->name, 'platform' => $device->platform, 'app_version' => $device->appVersion, 'last_seen_at' => now(), 'revoked_at' => null];
            if ($existing) {
                DB::table('pp_devices')->where('id', $existing->id)->update($values);
                $deviceId = $existing->id;
                DB::table('pp_tokens')->where('device_id', $deviceId)->delete();
            } else {
                $deviceId = DB::table('pp_devices')->insertGetId($values + ['user_id' => $userId, 'device_uuid' => $device->uuid]);
            }

            $secret = Str::random(40);
            $expires = now()->addDays((int) config('paisapilot.token_ttl_days'));
            $id = DB::table('pp_tokens')->insertGetId([
                'user_id' => $userId, 'device_id' => $deviceId, 'token_hash' => hash('sha256', $secret), 'expires_at' => $expires, 'last_used_at' => now(),
            ]);

            return ['token' => "$id|$secret", 'expiresAt' => $expires->utc()->toIso8601ZuluString()];
        }, 3);
    }

    /** @return array{0: object, 1: object} token and user */
    public function resolve(?string $plain): array
    {
        $refuse = new PpException(401, 'unauthenticated', 'Sign in again.');
        [$id, $secret] = array_pad(explode('|', (string) $plain, 2), 2, '');
        if (! ctype_digit($id) || strlen($id) > 18 || $secret === '' || strlen($secret) > 128) {
            throw $refuse;
        }
        $token = DB::table('pp_tokens')->where('id', (int) $id)->first();
        if (! $token || ! hash_equals($token->token_hash, hash('sha256', $secret)) || $token->revoked_at !== null) {
            throw $refuse;
        }
        if (now()->greaterThanOrEqualTo($token->expires_at)) {
            throw new PpException(401, 'token_expired', 'Your sign-in has expired.');
        }
        $user = DB::table('pp_users')->where('id', $token->user_id)->first();
        if (! $user) {
            throw $refuse;
        }
        if ($token->last_used_at === null || now()->subHour()->greaterThan($token->last_used_at)) {
            DB::table('pp_tokens')->where('id', $token->id)->update(['last_used_at' => now(), 'expires_at' => now()->addDays((int) config('paisapilot.token_ttl_days'))]);
            DB::table('pp_devices')->where('id', $token->device_id)->update(['last_seen_at' => now()]);
        }

        return [$token, $user];
    }

    public function revokeAll(int $userId, ?int $exceptTokenId = null): int
    {
        return DB::table('pp_tokens')->where('user_id', $userId)->when($exceptTokenId, fn ($q) => $q->where('id', '!=', $exceptTokenId))->delete();
    }
}
