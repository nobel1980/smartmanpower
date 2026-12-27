<?php

use Tests\Concerns\UsesTenantDatabase;
use Tests\TestCase;

/*
| Feature tests boot the Laravel app against PostgreSQL (smartmanpower_test).
| Tenant-leakage tests must use ->group('tenant-leakage') so `make leakage`
| and CI can run them separately.
*/
pest()->extend(TestCase::class)
    ->use(UsesTenantDatabase::class)
    ->in('Feature');
