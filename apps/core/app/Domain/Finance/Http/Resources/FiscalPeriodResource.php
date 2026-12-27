<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\FiscalPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FiscalPeriod
 */
final class FiscalPeriodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'status' => $this->status,
            'locked_by' => $this->whenLoaded('lockedBy', fn () => $this->lockedBy !== null ? [
                'id' => $this->lockedBy->id,
                'name' => $this->lockedBy->name,
            ] : null),
            'locked_at' => $this->locked_at?->toISOString(),
            'lock_reason' => $this->lock_reason,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
