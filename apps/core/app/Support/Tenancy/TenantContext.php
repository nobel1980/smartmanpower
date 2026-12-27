<?php

namespace App\Support\Tenancy;

use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Holds the active tenant for the current request or job.
 *
 * Scoped to the container request/job lifecycle. Use runAs() to execute code
 * inside a DB transaction with PostgreSQL's app.current_tenant setting applied
 * via SET LOCAL semantics (set_config(..., true)) and Spatie's PermissionRegistrar
 * team ID and cache key isolated to that tenant.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function current(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?string
    {
        return $this->tenant?->id;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $previousCacheKey = $registrar->cacheKey;

        $this->tenant = $tenant;
        $registrar->setPermissionsTeamId($tenant->id);
        $registrar->cacheKey = 'spatie.permission.cache.tenant.'.$tenant->id;
        $registrar->clearPermissionsCollection();

        try {
            return DB::transaction(function () use ($tenant, $previous, $callback): mixed {
                $this->applyDbSetting($tenant->id);

                $result = $callback();

                // Restore on normal return; if $callback throws, Postgres rolls back
                // the transaction/savepoint and automatically reverts set_config(..., true).
                $this->applyDbSetting($previous !== null ? $previous->id : '');

                return $result;
            });
        } finally {
            $this->tenant = $previous;
            $registrar->setPermissionsTeamId($previousTeamId);
            $registrar->cacheKey = $previousCacheKey;
            $registrar->clearPermissionsCollection();
        }
    }

    private function applyDbSetting(string $tenantId): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantId]);
        }
    }
}
