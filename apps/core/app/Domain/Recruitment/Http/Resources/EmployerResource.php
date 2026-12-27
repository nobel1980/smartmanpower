<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Models\EmployerContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employer
 */
final class EmployerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'employer_code' => $this->employer_code,
            'company_name' => $this->company_name,
            'country' => $this->country,
            'city' => $this->city,
            'industry' => $this->industry,
            'license_number' => $this->license_number,
            'website' => $this->website,
            'address' => $this->address,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'demands_count' => $this->whenCounted('demands'),
            'contacts' => $this->whenLoaded('contacts', fn (): array => $this->contacts->map(
                static fn (EmployerContact $contact): array => [
                    'id' => $contact->id,
                    'name' => $contact->name,
                    'designation' => $contact->designation,
                    'email' => $contact->email,
                    'phone' => $contact->phone,
                    'whatsapp' => $contact->whatsapp,
                    'is_primary' => $contact->is_primary,
                ]
            )->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
