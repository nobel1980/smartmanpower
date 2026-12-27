<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\Candidate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Safe list representation: masks passport & national ID to last 4 characters only.
 *
 * @mixin Candidate
 */
final class CandidateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'candidate_code' => $this->candidate_code,
            'full_name' => $this->full_name,
            'gender' => $this->gender,
            'primary_trade' => $this->primary_trade,
            'phone' => $this->phone,
            'district' => $this->district,
            'passport_no_last4' => $this->passport_no_last4,
            'passport_expiry_date' => $this->passport_expiry_date?->toDateString(),
            'national_id_last4' => $this->national_id_last4,
            'branch_id' => $this->branch_id,
            'sub_agent_id' => $this->sub_agent_id,
            'branch' => $this->whenLoaded('branch', function (): ?array {
                return $this->branch !== null ? [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                ] : null;
            }),
            'sub_agent' => $this->whenLoaded('subAgent', function (): ?array {
                return $this->subAgent !== null ? [
                    'id' => $this->subAgent->id,
                    'name' => $this->subAgent->name,
                    'code' => $this->subAgent->code,
                ] : null;
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
