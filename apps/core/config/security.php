<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Blind Index HMAC Key
    |--------------------------------------------------------------------------
    |
    | Secret key used by BlindIndexer to compute deterministic HMAC-SHA256
    | digests for exact-match searches on encrypted PII fields (passport no.,
    | national ID). Keep distinct from APP_KEY in production.
    |
    */
    'blind_index_key' => env('BLIND_INDEX_KEY') ?: env('APP_KEY', ''),
];
