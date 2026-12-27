<?php

namespace App\Domain\Agency\Actions;

use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Idempotently seeds the global permission catalog and default tenant roles.
 * Reusable by Milestone 1.4 agency onboarding.
 */
final class SeedTenantRoles
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function execute(Tenant $tenant): void
    {
        foreach (RoleCatalog::allPermissions() as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        $this->tenantContext->runAs($tenant, function () use ($tenant): void {
            foreach (RoleCatalog::rolePermissions() as $roleName => $permissions) {
                $role = Role::query()->firstOrCreate([
                    'tenant_id' => $tenant->id,
                    'name' => $roleName,
                    'guard_name' => 'web',
                ]);

                $role->syncPermissions($permissions);
            }
        });
    }
}
