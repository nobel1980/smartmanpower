<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\AiQuotaPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiQuotaPolicy
 */
final class AiQuotaPolicyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'meter_key' => $this->meter_key,
            'monthly_limit' => $this->monthly_limit,
            'hard_cap' => $this->hard_cap,
            'overage_unit_price' => $this->overage_unit_price,
            'currency' => $this->currency,
            'warn_threshold_pct' => $this->warn_threshold_pct,
        ];
    }
}
