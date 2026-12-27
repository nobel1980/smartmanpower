<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlanFeature;
use App\Domain\Platform\Support\FeatureCatalog;

/**
 * Idempotently seeds the starter, growth, and enterprise plans and their entitlements.
 */
final class SeedDefaultPlans
{
    public function execute(): void
    {
        foreach (FeatureCatalog::defaultPlans() as $definition) {
            $plan = Plan::query()->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'monthly_price' => $definition['monthly_price'],
                    'currency' => $definition['currency'],
                    'is_active' => true,
                    'sort_order' => $definition['sort_order'],
                ]
            );

            foreach ($definition['features'] as $feature) {
                PlanFeature::query()->updateOrCreate(
                    [
                        'plan_id' => $plan->id,
                        'feature_key' => $feature['feature_key'],
                    ],
                    [
                        'enabled' => $feature['enabled'],
                        'limit_value' => $feature['limit_value'],
                    ]
                );
            }
        }
    }
}
