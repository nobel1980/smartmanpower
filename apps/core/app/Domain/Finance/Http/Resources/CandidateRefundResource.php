<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\CandidateRefund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CandidateRefund
 */
final class CandidateRefundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'refund_no' => $this->refund_no,
            'candidate_receivable_id' => $this->candidate_receivable_id,
            'receivable' => $this->whenLoaded('receivable', fn () => $this->receivable !== null ? [
                'id' => $this->receivable->id,
                'receivable_code' => $this->receivable->receivable_code,
                'candidate_name' => $this->receivable->relationLoaded('candidate') ? $this->receivable->candidate?->full_name : null,
            ] : null),
            'processing_task_id' => $this->processing_task_id,
            'refund_date' => $this->refund_date->toDateString(),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'reason_type' => $this->reason_type,
            'reason' => $this->reason,
            'payout_account_id' => $this->payout_account_id,
            'payout_account' => $this->whenLoaded('payoutAccount', fn () => $this->payoutAccount !== null ? [
                'id' => $this->payoutAccount->id,
                'code' => $this->payoutAccount->code,
                'name' => $this->payoutAccount->name,
            ] : null),
            'status' => $this->status,
            'journal_entry_id' => $this->journal_entry_id,
            'approved_at' => $this->approved_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
