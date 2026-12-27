<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\Tenant;
use App\Support\Features\FeatureGate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tenant
 */
final class TenantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Tenant $tenant */
        $tenant = $this->resource;
        $subscription = $tenant->activeSubscription;
        $plan = $subscription?->plan;

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'status' => $tenant->status,
            'subscription' => $subscription !== null ? [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'starts_at' => $subscription->starts_at->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'plan' => $plan !== null ? [
                    'id' => $plan->id,
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'monthly_price' => $plan->monthly_price,
                    'currency' => $plan->currency,
                ] : null,
            ] : null,
            'features' => app(FeatureGate::class)->all($tenant),
            'created_at' => $tenant->created_at?->toIso8601String(),
            'updated_at' => $tenant->updated_at?->toIso8601String(),
        ];
    }
}
