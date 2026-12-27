<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\PaymentScheduleItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentScheduleItem
 */
final class PaymentScheduleItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'installment_no' => $this->installment_no,
            'label' => $this->label,
            'stage_code' => $this->stage_code,
            'due_date' => $this->due_date->toDateString(),
            'amount' => $this->amount,
            'paid_amount' => $this->paid_amount,
            'status' => $this->status,
        ];
    }
}
