<?php

namespace App\Support;

/** A small, dependency-free reader of the User-Agent header: is it a crawler, what device, browser and system. */
class UserAgent
{
    /** Crawlers worth naming (shown separately so you can see Google visiting). Order matters: first match wins. */
    private const BOTS = [
        'Googlebot' => 'googlebot|google-inspectiontool|apis-google|adsbot-google|mediapartners-google|google-read-aloud|googleother', 'Bingbot' => 'bingbot|bingpreview|msnbot',
        'Yandex' => 'yandex', 'Baidu' => 'baiduspider', 'DuckDuckGo' => 'duckduckbot', 'Facebook' => 'facebookexternalhit|facebot', 'WhatsApp preview' => 'whatsapp/',
        'Twitter' => 'twitterbot', 'LinkedIn' => 'linkedinbot', 'Ahrefs' => 'ahrefsbot', 'Semrush' => 'semrushbot', 'Apple' => 'applebot', 'Uptime check' => 'uptimerobot|pingdom|statuscake|site24x7',
        'Other crawler' => 'bot\b|crawl|spider|slurp|scrape|fetch|monitor|headlesschrome|python-requests|curl/|wget|httpclient|go-http|java/|libwww|okhttp|axios|node-fetch|preview|lighthouse|pagespeed|gtmetrix',
    ];

    /** @return array{is_bot: bool, bot_name: ?string, device: string, browser: ?string, os: ?string} */
    public static function parse(?string $ua): array
    {
        $ua = (string) $ua;
        if ($ua === '') {
            return ['is_bot' => true, 'bot_name' => 'No user agent', 'device' => 'desktop', 'browser' => null, 'os' => null];
        }

        foreach (self::BOTS as $name => $pattern) {
            if (preg_match('~'.$pattern.'~i', $ua)) {
                return ['is_bot' => true, 'bot_name' => $name, 'device' => 'desktop', 'browser' => null, 'os' => null];
            }
        }

        return ['is_bot' => false, 'bot_name' => null, 'device' => self::device($ua), 'browser' => self::browser($ua), 'os' => self::os($ua)];
    }

    private static function device(string $ua): string
    {
        if (preg_match('/ipad|tablet|kindle|silk|playbook|(android(?!.*mobile))/i', $ua)) {
            return 'tablet';
        }

        return preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|windows phone/i', $ua) ? 'mobile' : 'desktop';
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/edg(e|a|ios)?\//i', $ua) => 'Edge',
            (bool) preg_match('/opr\/|opera/i', $ua) => 'Opera',
            (bool) preg_match('/samsungbrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/firefox|fxios/i', $ua) => 'Firefox',
            (bool) preg_match('/crios|chrome/i', $ua) => 'Chrome',
            (bool) preg_match('/safari/i', $ua) => 'Safari',
            default => 'Other',
        };
    }

    private static function os(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/windows/i', $ua) => 'Windows',
            (bool) preg_match('/iphone|ipad|ipod/i', $ua) => 'iOS',
            (bool) preg_match('/android/i', $ua) => 'Android',
            (bool) preg_match('/mac os x|macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/cros/i', $ua) => 'ChromeOS',
            (bool) preg_match('/linux/i', $ua) => 'Linux',
            default => 'Other',
        };
    }
}
