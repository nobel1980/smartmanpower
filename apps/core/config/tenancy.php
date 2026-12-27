<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Central Domain
    |--------------------------------------------------------------------------
    |
    | Tenant subdomains are resolved relative to this host, e.g.
    | <slug>.smartmanpower.test. Bare central domain requests rely on the
    | authenticated user's tenant.
    |
    */
    'central_domain' => env('TENANCY_CENTRAL_DOMAIN', env('APP_DOMAIN', 'smartmanpower.test')),

    /*
    |--------------------------------------------------------------------------
    | Reserved Subdomains
    |--------------------------------------------------------------------------
    |
    | Subdomains that are never treated as tenant slugs.
    |
    */
    'reserved_subdomains' => ['www', 'api', 'admin'],
];
