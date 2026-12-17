<?php

/*
| Paisa Pilot: a separate personal-finance app served by this project under /api/pp/v1. It shares nothing with the clinic
| system. Off unless PAISA_PILOT_ENABLED=true. Nothing here is a secret.
*/
return [
    'enabled' => (bool) env('PAISA_PILOT_ENABLED', false),
    'registration' => (bool) env('PAISA_PILOT_REGISTRATION', true),
    'max_users' => (int) env('PAISA_PILOT_MAX_USERS', 500),
    'secret' => (string) env('PAISA_PILOT_SECRET', ''),   // keyed hashes; APP_KEY is used when empty
    'min_app_version' => '1.1.0',
    'token_ttl_days' => 90,
    'max_devices' => 5,
    'limits' => [
        'body_bytes' => 1_048_576,
        'receipt_bytes' => 1_500_000,
        'storage_bytes' => 104_857_600,
        'changes_per_mutation' => 500,
        'mutations_per_push' => 50,
        'records_per_chunk' => 500,
        'page' => 500,
    ],
    'rate' => [
        'token_per_minute' => 120,
        'register_per_hour' => 3,
        'register_per_day' => 10,
        'register_attempts_per_hour' => 30,
        'login_per_minute' => 5,
        'login_ip_per_minute' => 20,
        'login_user_per_hour' => 30,
        'recover_per_hour' => 5,
        'recover_ip_per_hour' => 20,
    ],
];
