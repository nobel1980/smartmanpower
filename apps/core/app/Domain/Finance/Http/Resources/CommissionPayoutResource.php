<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\CommissionPayout;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CommissionPayout
 */
final class CommissionPayoutResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'payout_no' => $this->payout_no,
            'sub_agent_id' => $this->sub_agent_id,
            'sub_agent' => $this->whenLoaded('subAgent', fn () => $this->subAgent !== null ? [
                'id' => $this->subAgent->id,
                'name' => $this->subAgent->name,
                'code' => $this->subAgent->code,
            ] : null),
            'payout_date' => $this->payout_date->toDateString(),
            'total_amount' => $this->total_amount,
            'currency' => $this->currency,
            'paid_amount' => $this->paid_amount,
            'paid_currency' => $this->paid_currency,
            'exchange_rate_id' => $this->exchange_rate_id,
            'applied_rate' => $this->applied_rate,
            'payment_method' => $this->payment_method,
            'payout_account_id' => $this->payout_account_id,
            'payout_account' => $this->whenLoaded('payoutAccount', fn () => $this->payoutAccount !== null ? [
                'id' => $this->payoutAccount->id,
                'code' => $this->payoutAccount->code,
                'name' => $this->payoutAccount->name,
            ] : null),
            'reference_no' => $this->reference_no,
            'notes' => $this->notes,
            'journal_entry_id' => $this->journal_entry_id,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'commission_id' => $item->commission_id,
                'commission_code' => $item->relationLoaded('commission') ? $item->commission?->commission_code : null,
                'amount' => $item->amount,
            ])->values()->all()),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
