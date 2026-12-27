<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlanFeature;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Plan
 */
final class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'monthly_price' => $this->monthly_price,
            'currency' => $this->currency,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'features' => $this->whenLoaded('features', function (): array {
                return $this->features->map(static fn (PlanFeature $feature): array => [
                    'feature_key' => $feature->feature_key,
                    'enabled' => $feature->enabled,
                    'limit_value' => $feature->limit_value,
                    'config' => $feature->config,
                ])->values()->all();
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
