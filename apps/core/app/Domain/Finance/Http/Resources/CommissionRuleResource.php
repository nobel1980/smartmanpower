<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\CommissionRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CommissionRule
 */
final class CommissionRuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'sub_agent_id' => $this->sub_agent_id,
            'sub_agent' => $this->whenLoaded('subAgent', fn () => $this->subAgent !== null ? [
                'id' => $this->subAgent->id,
                'name' => $this->subAgent->name,
                'code' => $this->subAgent->code,
            ] : null),
            'demand_id' => $this->demand_id,
            'demand' => $this->whenLoaded('demand', fn () => $this->demand !== null ? [
                'id' => $this->demand->id,
                'demand_code' => $this->demand->demand_code,
                'title' => $this->demand->title,
            ] : null),
            'calculation_type' => $this->calculation_type,
            'fixed_amount' => $this->fixed_amount,
            'percent_rate' => $this->percent_rate,
            'currency' => $this->currency,
            'trigger_stage_code' => $this->trigger_stage_code,
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
