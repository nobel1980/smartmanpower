<?php

namespace App\Domain\Finance\Http\Resources;

use App\Domain\Finance\Models\Commission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Commission
 */
final class CommissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var numeric-string $amt */
        $amt = is_numeric($this->amount) ? $this->amount : '0';
        /** @var numeric-string $paid */
        $paid = is_numeric($this->paid_amount) ? $this->paid_amount : '0';

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'commission_code' => $this->commission_code,
            'sub_agent_id' => $this->sub_agent_id,
            'sub_agent' => $this->whenLoaded('subAgent', fn () => $this->subAgent !== null ? [
                'id' => $this->subAgent->id,
                'name' => $this->subAgent->name,
                'code' => $this->subAgent->code,
            ] : null),
            'candidate_id' => $this->candidate_id,
            'candidate' => $this->whenLoaded('candidate', fn () => $this->candidate !== null ? [
                'id' => $this->candidate->id,
                'candidate_code' => $this->candidate->candidate_code,
                'full_name' => $this->candidate->full_name,
            ] : null),
            'application_id' => $this->application_id,
            'commission_rule_id' => $this->commission_rule_id,
            'rule' => $this->whenLoaded('rule', fn () => $this->rule !== null ? [
                'id' => $this->rule->id,
                'name' => $this->rule->name,
                'calculation_type' => $this->rule->calculation_type,
            ] : null),
            'stage_code' => $this->stage_code,
            'amount' => $this->amount,
            'paid_amount' => $this->paid_amount,
            'remaining_amount' => bcsub($amt, $paid, 4),
            'currency' => $this->currency,
            'status' => $this->status,
            'accrual_journal_entry_id' => $this->accrual_journal_entry_id,
            'reversal_journal_entry_id' => $this->reversal_journal_entry_id,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
