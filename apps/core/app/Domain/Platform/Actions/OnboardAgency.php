<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Finance\Actions\SeedDefaultChartOfAccounts;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Atomically onboards a new recruitment agency:
 *   Tenant + active Subscription + 5 default roles + HQ Branch + default pipeline + Agency Admin user.
 */
final class OnboardAgency
{
    public function __construct(
        private readonly SeedTenantRoles $seedTenantRoles,
        private readonly SeedDefaultPipeline $seedDefaultPipeline,
        private readonly SeedDefaultChartOfAccounts $seedDefaultChartOfAccounts,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     slug: string,
     *     plan_code: string,
     *     admin_name: string,
     *     admin_email: string,
     *     admin_password: string,
     *     hq_branch_name?: string|null,
     *     hq_branch_code?: string|null,
     *     hq_branch_city?: string|null
     * }  $data
     */
    public function execute(array $data): Tenant
    {
        return DB::transaction(function () use ($data): Tenant {
            /** @var Plan $plan */
            $plan = Plan::query()
                ->where('code', $data['plan_code'])
                ->where('is_active', true)
                ->firstOrFail();

            /** @var Tenant $tenant */
            $tenant = Tenant::query()->create([
                'name' => $data['name'],
                'slug' => strtolower($data['slug']),
                'status' => Tenant::STATUS_ACTIVE,
                'settings' => [],
            ]);

            Subscription::query()->create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => now(),
                'ends_at' => null,
            ]);

            $this->seedTenantRoles->execute($tenant);
            $this->seedDefaultPipeline->execute($tenant);
            $this->seedDefaultChartOfAccounts->execute($tenant);

            $this->tenantContext->runAs($tenant, function () use ($data, $tenant): void {
                Branch::query()->create([
                    'tenant_id' => $tenant->id,
                    'name' => $data['hq_branch_name'] ?? "{$data['name']} HQ",
                    'code' => strtoupper($data['hq_branch_code'] ?? 'HQ'),
                    'city' => $data['hq_branch_city'] ?? 'Dhaka',
                    'is_active' => true,
                ]);

                /** @var User $admin */
                $admin = User::query()->create([
                    'tenant_id' => $tenant->id,
                    'name' => $data['admin_name'],
                    'email' => strtolower(trim($data['admin_email'])),
                    'email_verified_at' => now(),
                    'password' => Hash::make($data['admin_password']),
                ]);

                $admin->assignRole(RoleCatalog::AGENCY_ADMIN);
            });

            return $tenant->load(['activeSubscription.plan', 'featureFlags']);
        });
    }
}
