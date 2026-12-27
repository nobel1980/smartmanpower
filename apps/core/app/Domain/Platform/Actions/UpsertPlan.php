<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlanFeature;
use Illuminate\Support\Facades\DB;

final class UpsertPlan
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(array $attributes, ?Plan $plan = null): Plan
    {
        return DB::transaction(function () use ($attributes, $plan): Plan {
            /** @var list<array{feature_key: string, enabled: bool, limit_value?: int|null, config?: array<string, mixed>}>|null $features */
            $features = $attributes['features'] ?? null;
            unset($attributes['features']);

            if ($plan === null) {
                /** @var Plan $plan */
                $plan = Plan::query()->create($attributes);
            } else {
                $plan->update($attributes);
            }

            if (is_array($features)) {
                foreach ($features as $feature) {
                    PlanFeature::query()->updateOrCreate(
                        [
                            'plan_id' => $plan->id,
                            'feature_key' => $feature['feature_key'],
                        ],
                        [
                            'enabled' => $feature['enabled'],
                            'limit_value' => $feature['limit_value'] ?? null,
                            'config' => $feature['config'] ?? [],
                        ]
                    );
                }
            }

            return $plan->load('features');
        });
    }
}
