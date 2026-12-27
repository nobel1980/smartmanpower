<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\UsageMeter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UsageMeter
 */
final class UsageMeterResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'meter_key' => $this->meter_key,
            'period_month' => $this->period_month,
            'used_units' => $this->used_units,
            'quota_limit' => $this->quota_limit,
            'overage_units' => $this->overage_units,
            'last_recorded_at' => $this->last_recorded_at?->toISOString(),
        ];
    }
}
