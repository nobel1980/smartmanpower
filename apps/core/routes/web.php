<?php

use Illuminate\Support\Facades\Route;

/*
| Laravel serves the API only. The UI lives in apps/web (Next.js).
*/
Route::get('/', fn () => response()->json([
    'service' => 'smartmanpower-core',
    'status' => 'ok',
]));
