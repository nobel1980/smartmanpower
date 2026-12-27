<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class UpdateTenant
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(Tenant $tenant, array $attributes): Tenant
    {
        return DB::transaction(function () use ($tenant, $attributes): Tenant {
            $planCode = $attributes['plan_code'] ?? null;
            unset($attributes['plan_code']);

            if ($attributes !== []) {
                $tenant->update($attributes);
            }

            if (is_string($planCode)) {
                /** @var Plan $plan */
                $plan = Plan::query()
                    ->where('code', $planCode)
                    ->where('is_active', true)
                    ->firstOrFail();

                Subscription::query()
                    ->where('tenant_id', $tenant->id)
                    ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIALING])
                    ->update([
                        'status' => Subscription::STATUS_CANCELED,
                        'ends_at' => now(),
                    ]);

                Subscription::query()->create([
                    'tenant_id' => $tenant->id,
                    'plan_id' => $plan->id,
                    'status' => Subscription::STATUS_ACTIVE,
                    'starts_at' => now(),
                    'ends_at' => null,
                ]);
            }

            return $tenant->fresh(['activeSubscription.plan', 'featureFlags']) ?? $tenant;
        });
    }
}
