<?php

return [
    'disk' => env('DOCUMENTS_DISK', 's3'),
    'signing_disk' => env('DOCUMENTS_SIGNING_DISK', 's3_public'),

    'allowed_mime_types' => [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ],

    'max_size_bytes' => 15 * 1024 * 1024, // 15 MB

    'presign_ttl_minutes' => 15,

    'virus_scanner' => env('DOCUMENTS_VIRUS_SCANNER', 'stub'),

    'clamav' => [
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => 10,
    ],

    // Reminder buckets (days remaining until expiry; 0 means expired today or earlier).
    'expiry_reminder_days' => [60, 30, 14, 7, 1, 0],

    'expiring_soon_days' => 30,
];
