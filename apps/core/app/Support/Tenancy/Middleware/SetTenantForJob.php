<?php

namespace App\Support\Tenancy\Middleware;

use App\Domain\Platform\Models\Tenant;
use App\Support\Tenancy\Contracts\TenantAware;
use App\Support\Tenancy\TenantContext;
use Closure;
use RuntimeException;

/**
 * Queue middleware that wraps TenantAware jobs in TenantContext::runAs().
 */
final class SetTenantForJob
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(object $job, Closure $next): mixed
    {
        if (! $job instanceof TenantAware) {
            return $next($job);
        }

        $tenant = Tenant::query()->find($job->tenantId());

        if ($tenant === null || ! $tenant->isActive()) {
            throw new RuntimeException("Tenant [{$job->tenantId()}] is missing or inactive.");
        }

        return $this->tenantContext->runAs($tenant, fn (): mixed => $next($job));
    }
}
