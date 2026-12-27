<?php

namespace App\Support\Features;

use App\Domain\Platform\Models\FeatureFlag;
use App\Domain\Platform\Models\PlanFeature;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\FeatureCatalog;
use App\Support\Tenancy\TenantContext;

/**
 * Resolves feature entitlements for the active (or specified) tenant.
 *
 * Precedence (fail-closed default: false):
 *   1. Missing or inactive tenant -> false
 *   2. Per-tenant feature_flags override -> wins
 *   3. Global feature_flags kill-switch (tenant_id IS NULL, enabled = false) -> false
 *   4. Active subscription's plan_features entitlement
 *   5. Default -> false
 */
final class FeatureGate
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function enabled(string $featureKey, ?Tenant $tenant = null): bool
    {
        $resolved = $tenant ?? $this->tenantContext->current();

        if ($resolved === null || ! $resolved->isActive()) {
            return false;
        }

        $tenantFlag = FeatureFlag::query()
            ->where('tenant_id', $resolved->id)
            ->where('feature_key', $featureKey)
            ->first();

        if ($tenantFlag !== null) {
            return $tenantFlag->enabled;
        }

        $globalFlag = FeatureFlag::query()
            ->whereNull('tenant_id')
            ->where('feature_key', $featureKey)
            ->first();

        if ($globalFlag !== null && ! $globalFlag->enabled) {
            return false;
        }

        $subscription = $resolved->activeSubscription()->first();

        if ($subscription === null) {
            return false;
        }

        $planFeature = PlanFeature::query()
            ->where('plan_id', $subscription->plan_id)
            ->where('feature_key', $featureKey)
            ->first();

        return $planFeature !== null && $planFeature->enabled;
    }

    public function limit(string $featureKey, ?Tenant $tenant = null): ?int
    {
        $resolved = $tenant ?? $this->tenantContext->current();

        if ($resolved === null || ! $resolved->isActive()) {
            return null;
        }

        $tenantFlag = FeatureFlag::query()
            ->where('tenant_id', $resolved->id)
            ->where('feature_key', $featureKey)
            ->first();

        if ($tenantFlag !== null) {
            return $tenantFlag->enabled ? $tenantFlag->limit_value : null;
        }

        $globalFlag = FeatureFlag::query()
            ->whereNull('tenant_id')
            ->where('feature_key', $featureKey)
            ->first();

        if ($globalFlag !== null && ! $globalFlag->enabled) {
            return null;
        }

        $subscription = $resolved->activeSubscription()->first();

        if ($subscription === null) {
            return null;
        }

        $planFeature = PlanFeature::query()
            ->where('plan_id', $subscription->plan_id)
            ->where('feature_key', $featureKey)
            ->first();

        if ($planFeature === null || ! $planFeature->enabled) {
            return null;
        }

        return $planFeature->limit_value;
    }

    /**
     * @return array<string, bool>
     */
    public function all(?Tenant $tenant = null): array
    {
        $resolved = $tenant ?? $this->tenantContext->current();
        $map = [];

        foreach (FeatureCatalog::all() as $key) {
            $map[$key] = $this->enabled($key, $resolved);
        }

        return $map;
    }
}
