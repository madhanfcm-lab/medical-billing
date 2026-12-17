<?php

namespace App\PaisaPilot\Support;

use Illuminate\Support\Facades\RateLimiter;

class Limit
{
    /** Refuse when the key already used up its allowance, without counting. */
    public static function check(string $key, int $max): void
    {
        if (RateLimiter::tooManyAttempts("pp:$key", $max)) {
            throw new PpException(429, 'rate_limited', 'Too many attempts. Try again later.', ['retryAfter' => RateLimiter::availableIn("pp:$key")], ['Retry-After' => (string) RateLimiter::availableIn("pp:$key")]);
        }
    }

    public static function hit(string $key, int $max, int $seconds): void
    {
        self::check($key, $max);
        RateLimiter::hit("pp:$key", $seconds);
    }
}
