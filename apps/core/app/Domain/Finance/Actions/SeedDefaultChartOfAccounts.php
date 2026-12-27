<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * Idempotently seeds the starter chart of accounts for a recruitment agency.
 */
final class SeedDefaultChartOfAccounts
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function execute(Tenant $tenant): void
    {
        $this->tenantContext->runAs($tenant, function () use ($tenant): void {
            foreach (AccountCatalog::defaultAccounts() as $definition) {
                Account::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'code' => $definition['code'],
                    ],
                    [
                        'name' => $definition['name'],
                        'type' => $definition['type'],
                        'normal_balance' => $definition['normal_balance'],
                        'is_system' => $definition['is_system'],
                        'is_active' => true,
                        'description' => $definition['description'],
                    ]
                );
            }
        });
    }
}
