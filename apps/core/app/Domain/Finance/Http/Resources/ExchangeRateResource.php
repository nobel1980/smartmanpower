<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExchangeRate
 */
final class ExchangeRateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'base_currency' => $this->base_currency,
            'quote_currency' => $this->quote_currency,
            'rate' => $this->rate,
            'effective_date' => $this->effective_date->toDateString(),
            'source' => $this->source,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
