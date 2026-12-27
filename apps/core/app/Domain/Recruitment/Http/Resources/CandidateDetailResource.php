<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateExperience;
use App\Domain\Recruitment\Models\CandidateSkill;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full candidate detail representation including decrypted PII (only returned
 * on single-record detail / write endpoints, with viewed audit event logged).
 *
 * @mixin Candidate
 */
final class CandidateDetailResource extends JsonResource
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
            'branch_id' => $this->branch_id,
            'sub_agent_id' => $this->sub_agent_id,
            'created_by' => $this->created_by,
            'full_name' => $this->full_name,
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,
            'marital_status' => $this->marital_status,
            'nationality' => $this->nationality,
            'religion' => $this->religion,
            'education_level' => $this->education_level,
            'primary_trade' => $this->primary_trade,
            'phone' => $this->phone,
            'phone_normalized' => $this->phone_normalized,
            'alternate_phone' => $this->alternate_phone,
            'email' => $this->email,
            'district' => $this->district,
            'address' => $this->address,
            'passport_no' => $this->passport_no_encrypted,
            'passport_no_last4' => $this->passport_no_last4,
            'passport_expiry_date' => $this->passport_expiry_date?->toDateString(),
            'national_id' => $this->national_id_encrypted,
            'national_id_last4' => $this->national_id_last4,
            'notes' => $this->notes,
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
            'skills' => $this->whenLoaded('skills', function (): array {
                return $this->skills->map(static fn (CandidateSkill $skill): array => [
                    'id' => $skill->id,
                    'name' => $skill->name,
                    'level' => $skill->level,
                    'years_of_experience' => $skill->years_of_experience,
                ])->values()->all();
            }),
            'experiences' => $this->whenLoaded('experiences', function (): array {
                return $this->experiences->map(static fn (CandidateExperience $exp): array => [
                    'id' => $exp->id,
                    'job_title' => $exp->job_title,
                    'employer_name' => $exp->employer_name,
                    'country' => $exp->country,
                    'start_date' => $exp->start_date?->toDateString(),
                    'end_date' => $exp->end_date?->toDateString(),
                    'description' => $exp->description,
                ])->values()->all();
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
