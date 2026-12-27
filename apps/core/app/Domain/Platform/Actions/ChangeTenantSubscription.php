<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class ChangeTenantSubscription
{
    /**
     * @param  array{
     *     plan_code: string,
     *     status: string,
     *     ends_at?: string|null
     * }  $data
     */
    public function execute(Tenant $tenant, array $data): Subscription
    {
        return DB::transaction(function () use ($tenant, $data): Subscription {
            /** @var Plan $plan */
            $plan = Plan::query()
                ->where('code', $data['plan_code'])
                ->where('is_active', true)
                ->firstOrFail();

            /** @var Subscription|null $current */
            $current = Subscription::query()
                ->where('tenant_id', $tenant->id)
                ->latest('starts_at')
                ->first();

            if ($current !== null && $current->plan_id === $plan->id) {
                $current->update([
                    'status' => $data['status'],
                    'ends_at' => $data['ends_at'] ?? null,
                ]);

                return $current->load('plan');
            }

            if ($current !== null && in_array($current->status, [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIALING], true)) {
                $current->update([
                    'status' => Subscription::STATUS_CANCELED,
                    'ends_at' => now(),
                ]);
            }

            /** @var Subscription $subscription */
            $subscription = Subscription::query()->create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'status' => $data['status'],
                'starts_at' => now(),
                'ends_at' => $data['ends_at'] ?? null,
            ]);

            return $subscription->load('plan');
        });
    }
}
