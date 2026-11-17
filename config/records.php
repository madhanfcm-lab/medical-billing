<?php

/*
| Patient medical records (Phase 4).
| Documents (reports, X-rays, referrals) are stored on a PRIVATE disk (never public/) and only served through an authorized route.
*/
return [
    // Any disk that is not publicly served. "local" is storage/app/private.
    'disk' => env('RECORDS_DISK', 'local'),

    // Largest upload, in kilobytes.
    'max_upload_kb' => (int) env('RECORDS_MAX_UPLOAD_KB', 10240),

    // Real (content-sniffed) mime type => the extension the file is stored under. Nothing else is accepted.
    'allowed_mimes' => [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ],
];
