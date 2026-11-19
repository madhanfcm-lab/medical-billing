<?php

/*
| Browser security headers (App\Http\Middleware\SecurityHeaders).
|
| HONEST LIMITS of the Content-Security-Policy below: the views contain ~75 inline <script> blocks,
| inline event handlers and ~200 inline style="" attributes, so script-src and style-src still need
| 'unsafe-inline'. That means this CSP does NOT stop an injected inline <script>; it does restrict
| WHERE scripts/styles/fonts/frames/connections may be loaded from, blocks plugins (object-src),
| <base> hijacking, framing by other sites and form posts to foreign hosts.
| Moving to nonces would require refactoring every inline script/handler first.
|
| Every external host used by the views was derived from the code (partials/assets-head, assets-scripts,
| portal layout, error pages, public theme head, calendar, subscription/Razorpay). A test
| (SecurityHeadersTest) scans the views and fails if a new external host is not listed here.
| No 'unsafe-eval' is needed by any library in use.
*/
return [
    // Master switch for all headers.
    'headers' => (bool) env('SECURITY_HEADERS', true),

    // Content-Security-Policy; with report_only the policy is sent as Content-Security-Policy-Report-Only.
    'csp' => (bool) env('SECURITY_CSP', true),
    'csp_report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', false),

    // Strict-Transport-Security: only sent in production, over HTTPS.
    'hsts' => (bool) env('SECURITY_HSTS', true),
    'hsts_max_age' => 15552000, // 180 days

    'csp_sources' => [
        'script' => [
            'https://cdn.jsdelivr.net',
            'https://cdnjs.cloudflare.com',
            'https://cdn.datatables.net',
            'https://code.jquery.com',
            'https://checkout.razorpay.com',
        ],
        'style' => [
            'https://cdn.jsdelivr.net',
            'https://cdnjs.cloudflare.com',
            'https://cdn.datatables.net',
            'https://fonts.googleapis.com',
        ],
        'font' => [
            'https://cdn.jsdelivr.net',      // bootstrap-icons font files
            'https://fonts.gstatic.com',
        ],
        'connect' => [
            'https://api.razorpay.com',
            'https://lumberjack.razorpay.com',
        ],
        'frame' => [
            'https://api.razorpay.com',
            'https://checkout.razorpay.com',
        ],
        'form' => [
            'https://api.razorpay.com',
        ],
    ],
];
