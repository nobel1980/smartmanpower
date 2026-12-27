<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\EmployerContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Demand
 */
final class DemandResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $positionsLoaded = $this->relationLoaded('positions');
        $totalQuantity = $positionsLoaded
            ? (int) $this->positions->sum('quantity')
            : 0;
        $filledQuantity = $positionsLoaded
            ? (int) $this->positions->sum('filled_quantity')
            : 0;

        $letterFile = $this->relationLoaded('demandLetterFile') ? $this->demandLetterFile : null;

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'demand_code' => $this->demand_code,
            'employer_id' => $this->employer_id,
            'branch_id' => $this->branch_id,
            'title' => $this->title,
            'destination_country' => $this->destination_country,
            'status' => $this->status,
            'deadline' => $this->deadline?->toDateString(),
            'notes' => $this->notes,
            'status_changed_at' => $this->status_changed_at?->toIso8601String(),
            'total_quantity' => $totalQuantity,
            'filled_quantity' => $filledQuantity,
            'employer' => $this->whenLoaded('employer', function (): ?array {
                if ($this->employer === null) {
                    return null;
                }

                return [
                    'id' => $this->employer->id,
                    'employer_code' => $this->employer->employer_code,
                    'company_name' => $this->employer->company_name,
                    'country' => $this->employer->country,
                    'city' => $this->employer->city,
                    'contacts' => $this->employer->relationLoaded('contacts')
                        ? $this->employer->contacts->map(static fn (EmployerContact $contact): array => [
                            'id' => $contact->id,
                            'name' => $contact->name,
                            'designation' => $contact->designation,
                            'email' => $contact->email,
                            'phone' => $contact->phone,
                            'whatsapp' => $contact->whatsapp,
                            'is_primary' => $contact->is_primary,
                        ])->values()->all()
                        : [],
                ];
            }),
            'branch' => $this->whenLoaded('branch', function (): ?array {
                return $this->branch !== null ? [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                ] : null;
            }),
            'positions' => $this->whenLoaded('positions', fn (): array => $this->positions->map(
                static fn (DemandPosition $pos): array => [
                    'id' => $pos->id,
                    'trade' => $pos->trade,
                    'quantity' => $pos->quantity,
                    'filled_quantity' => $pos->filled_quantity,
                    'salary_amount' => $pos->salary_amount,
                    'salary_currency' => $pos->salary_currency,
                    'gender_requirement' => $pos->gender_requirement,
                    'min_age' => $pos->min_age,
                    'max_age' => $pos->max_age,
                    'min_experience_years' => $pos->min_experience_years,
                    'education_requirement' => $pos->education_requirement,
                    'food_provided' => $pos->food_provided,
                    'accommodation_provided' => $pos->accommodation_provided,
                    'overtime_provided' => $pos->overtime_provided,
                    'deadline' => $pos->deadline?->toDateString(),
                    'requirements_notes' => $pos->requirements_notes,
                ]
            )->values()->all()),
            'demand_letter' => $letterFile !== null ? [
                'id' => $letterFile->id,
                'original_name' => $letterFile->original_name,
                'mime_type' => $letterFile->mime_type,
                'size_bytes' => $letterFile->size_bytes,
                'upload_status' => $letterFile->upload_status,
                'scan_status' => $letterFile->scan_status,
                'scanned_at' => $letterFile->scanned_at?->toIso8601String(),
            ] : null,
            'can_download_letter' => $letterFile !== null && $letterFile->isUploaded() && $letterFile->isScanClean(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
