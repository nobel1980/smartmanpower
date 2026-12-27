<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\PlatformInvoiceLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlatformInvoiceLine
 */
final class PlatformInvoiceLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_no' => $this->line_no,
            'line_type' => $this->line_type,
            'meter_key' => $this->meter_key,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $this->unit_price,
            'amount' => $this->amount,
        ];
    }
}
