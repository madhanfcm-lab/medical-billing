<?php

namespace App\Services;

use App\Models\WebsiteEvent;
use App\Models\WebsiteVisit;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Records visits to the public website for the clinic's own Visitors page. It sets no cookie: a visitor is a fingerprint of
 * address + browser + day that changes every day, and the last part of the address is never stored.
 */
class VisitTracker
{
    /** Where the visitor came from, as a short label. */
    private const SOURCES = [
        'google' => 'google\.', 'bing' => 'bing\.com', 'duckduckgo' => 'duckduckgo\.', 'yahoo' => 'yahoo\.', 'facebook' => 'facebook\.com|fb\.com|l\.facebook', 'instagram' => 'instagram\.com',
        'whatsapp' => 'whatsapp\.com|wa\.me', 'youtube' => 'youtube\.com|youtu\.be', 'twitter' => 'twitter\.com|t\.co|x\.com', 'justdial' => 'justdial\.com', 'practo' => 'practo\.com',
    ];

    public function record(Request $request, int $organizationId, bool $staff = false): ?WebsiteVisit
    {
        $ua = UserAgent::parse($request->userAgent());
        [$host, $source] = $this->referrer($request);

        return WebsiteVisit::create([
            'organization_id' => $organizationId, 'visited_at' => now(), 'path' => Str::limit('/'.ltrim($request->path(), '/'), 300, ''),
            'referrer_host' => $host, 'source' => $source,
            'utm_source' => $this->clean($request->query('utm_source')), 'utm_medium' => $this->clean($request->query('utm_medium')), 'utm_campaign' => $this->clean($request->query('utm_campaign')),
            'device' => $ua['device'], 'browser' => $ua['browser'], 'os' => $ua['os'], 'is_bot' => $ua['is_bot'], 'is_staff' => $staff, 'bot_name' => $ua['bot_name'],
            'ip_masked' => $this->mask($request->ip()), 'visitor_hash' => $this->hash($request), 'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
        ]);
    }

    public function event(Request $request, int $organizationId, string $type, ?string $label, ?string $path): ?WebsiteEvent
    {
        $ua = UserAgent::parse($request->userAgent());
        if ($ua['is_bot']) {
            return null;
        }

        return WebsiteEvent::create([
            'organization_id' => $organizationId, 'occurred_at' => now(), 'type' => $type, 'label' => $this->clean($label, 120), 'path' => $this->clean($path, 300),
            'device' => $ua['device'], 'visitor_hash' => $this->hash($request),
        ]);
    }

    /** Same person, same day: the same value. Tomorrow it is different, so nobody can be followed over time. */
    public function hash(Request $request): string
    {
        return substr(hash('sha256', now()->toDateString().'|'.config('app.key').'|'.$request->ip().'|'.$request->userAgent()), 0, 16);
    }

    /** 49.37.12.200 → 49.37.12.0, and the end of an IPv6 address is dropped. */
    public function mask(?string $ip): ?string
    {
        if (! $ip) {
            return null;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        }

        return implode(':', array_slice(explode(':', $ip), 0, 3)).'::';
    }

    /** @return array{0: ?string, 1: string} */
    private function referrer(Request $request): array
    {
        $own = $request->getHost();
        $host = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $host = $host && $host !== $own ? preg_replace('/^www\./', '', $host) : null;

        // a link we put in an ad or a post says so itself
        $utm = strtolower((string) $request->query('utm_source'));
        foreach (self::SOURCES as $label => $pattern) {
            if (($utm !== '' && preg_match('/'.$pattern.'|^'.$label.'$/i', $utm)) || ($host && preg_match('/'.$pattern.'/i', $host))) {
                return [$host, $label];
            }
        }

        return [$host, $host ? 'other' : ($utm !== '' ? 'other' : 'direct')];
    }

    private function clean(mixed $value, int $max = 80): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : Str::limit(preg_replace('/[\x00-\x1F]/', '', $value), $max, '');
    }
}
