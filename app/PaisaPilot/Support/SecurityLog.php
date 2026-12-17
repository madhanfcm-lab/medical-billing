<?php

namespace App\PaisaPilot\Support;

use Illuminate\Support\Facades\DB;

/** Account events for spotting abuse. No usernames, passwords, codes, tokens or raw addresses. */
class SecurityLog
{
    public static function record(string $type, ?int $userId = null): void
    {
        DB::table('pp_security_events')->insert([
            'user_id' => $userId, 'type' => $type, 'created_at' => now(),
            'ip_hash' => hash_hmac('sha256', (string) request()->ip(), config('paisapilot.secret') ?: (string) config('app.key')),
        ]);
    }
}
