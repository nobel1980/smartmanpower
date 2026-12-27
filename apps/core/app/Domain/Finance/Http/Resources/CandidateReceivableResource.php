<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\CandidateReceivable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CandidateReceivable
 */
final class CandidateReceivableResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var numeric-string $total */
        $total = is_numeric($this->total_amount) ? $this->total_amount : '0';
        /** @var numeric-string $paid */
        $paid = is_numeric($this->paid_amount) ? $this->paid_amount : '0';

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'receivable_code' => $this->receivable_code,
            'candidate_id' => $this->candidate_id,
            'candidate' => $this->whenLoaded('candidate', fn () => $this->candidate !== null ? [
                'id' => $this->candidate->id,
                'candidate_code' => $this->candidate->candidate_code,
                'full_name' => $this->candidate->full_name,
            ] : null),
            'application_id' => $this->application_id,
            'total_amount' => $this->total_amount,
            'paid_amount' => $this->paid_amount,
            'refunded_amount' => $this->refunded_amount,
            'remaining_amount' => bcsub($total, $paid, 4),
            'currency' => $this->currency,
            'status' => $this->status,
            'revenue_recognized_at' => $this->revenue_recognized_at?->toISOString(),
            'journal_entry_id' => $this->journal_entry_id,
            'recognition_journal_entry_id' => $this->recognition_journal_entry_id,
            'notes' => $this->notes,
            'schedule_items' => PaymentScheduleItemResource::collection($this->whenLoaded('scheduleItems')),
            'receipts' => CandidateReceiptResource::collection($this->whenLoaded('receipts')),
            'refunds' => CandidateRefundResource::collection($this->whenLoaded('refunds')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
