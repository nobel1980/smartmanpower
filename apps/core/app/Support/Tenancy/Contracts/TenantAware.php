<?php

namespace App\Support\Tenancy\Contracts;

/**
 * Implemented by queued jobs that operate on tenant-owned data.
 *
 * Pair with the SetTenantForJob middleware so the DB transaction sets
 * app.current_tenant before the job touches any tenant table.
 */
interface TenantAware
{
    public function tenantId(): string;
}
