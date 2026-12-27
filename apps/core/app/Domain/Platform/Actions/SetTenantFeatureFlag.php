<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\FeatureFlag;
use App\Domain\Platform\Models\Tenant;

/**
 * Sets or clears (when $enabled === null) a per-tenant feature flag override.
 */
final class SetTenantFeatureFlag
{
    public function execute(Tenant $tenant, string $featureKey, ?bool $enabled, ?int $limitValue = null): ?FeatureFlag
    {
        if ($enabled === null) {
            FeatureFlag::query()
                ->where('tenant_id', $tenant->id)
                ->where('feature_key', $featureKey)
                ->delete();

            return null;
        }

        /** @var FeatureFlag $flag */
        $flag = FeatureFlag::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'feature_key' => $featureKey,
            ],
            [
                'enabled' => $enabled,
                'limit_value' => $limitValue,
            ]
        );

        return $flag;
    }
}
