<?php

/*
| REST API (Phase 10, /api/v1). Everything is overridable from .env; nothing here is a secret.
*/
return [
    // Days a token stays valid after it is issued. Revoke earlier with POST /api/v1/auth/logout.
    'token_ttl_days' => (int) env('API_TOKEN_TTL_DAYS', 30),

    // Tokens one person may hold at once; issuing another revokes the oldest.
    'max_tokens_per_user' => (int) env('API_MAX_TOKENS_PER_USER', 10),

    // Requests a minute: per token (or per IP when there is none), plus a wider per-IP ceiling that also catches token guessing.
    'rate_limit_per_token' => (int) env('API_RATE_LIMIT', 120),
    'rate_limit_per_ip' => (int) env('API_RATE_LIMIT_IP', 300),

    // Login is stricter: attempts a minute per e-mail + IP, and per IP.
    'login_attempts_per_email' => (int) env('API_LOGIN_ATTEMPTS', 5),
    'login_attempts_per_ip' => (int) env('API_LOGIN_ATTEMPTS_IP', 20),

    'per_page' => 25,
    'max_per_page' => 100,

    // What a token may be limited to (a token also needs the person's own permission: both must allow). "*" = everything.
    'abilities' => [
        'patients:read', 'appointments:read', 'appointments:write', 'visits:read',
        'invoices:read', 'payments:read', 'treatments:read', 'dashboard:read',
    ],
];
