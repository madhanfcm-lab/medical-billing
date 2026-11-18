<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Which surface (marketing, app, admin) a host belongs to, and links between the surfaces (CONTRACTS.md section 1). */
class Hosts
{
    public const MARKETING = 'marketing';

    public const APP = 'app';

    public const ADMIN = 'admin';

    public static function enforced(): bool
    {
        return (bool) config('hosts.enforce');
    }

    public static function host(string $surface): string
    {
        return (string) config('hosts.'.$surface);
    }

    /** The surface a host name serves, or null for an unknown host. ("www." of the marketing host is marketing too.) */
    public static function surfaceOf(string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));
        if ($host === self::host(self::MARKETING) || $host === 'www.'.self::host(self::MARKETING)) {
            return self::MARKETING;
        }
        if ($host === self::host(self::APP)) {
            return self::APP;
        }
        if ($host === self::host(self::ADMIN)) {
            return self::ADMIN;
        }

        return null;
    }

    /** An absolute link to a path on another surface, using the current request's scheme and port. */
    public static function url(string $surface, string $path = '/', ?Request $request = null): string
    {
        $request ??= request();
        $port = (int) $request->getPort();
        $secure = $request->isSecure();
        $suffix = ($port === 0 || ($secure && $port === 443) || (! $secure && $port === 80)) ? '' : ':'.$port;

        return ($secure ? 'https' : 'http').'://'.self::host($surface).$suffix.'/'.ltrim($path, '/');
    }
}
