<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\CandidateReceipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CandidateReceipt
 */
final class CandidateReceiptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_no' => $this->receipt_no,
            'candidate_receivable_id' => $this->candidate_receivable_id,
            'payment_schedule_item_id' => $this->payment_schedule_item_id,
            'receipt_date' => $this->receipt_date->toDateString(),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'paid_amount' => $this->paid_amount,
            'paid_currency' => $this->paid_currency,
            'exchange_rate_id' => $this->exchange_rate_id,
            'applied_rate' => $this->applied_rate,
            'payment_method' => $this->payment_method,
            'deposit_account_id' => $this->deposit_account_id,
            'deposit_account' => $this->whenLoaded('depositAccount', fn () => $this->depositAccount !== null ? [
                'id' => $this->depositAccount->id,
                'code' => $this->depositAccount->code,
                'name' => $this->depositAccount->name,
            ] : null),
            'reference_no' => $this->reference_no,
            'notes' => $this->notes,
            'journal_entry_id' => $this->journal_entry_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
