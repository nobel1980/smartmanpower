<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Employer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateEmployer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $actor = null): Employer
    {
        return DB::transaction(function () use ($data, $actor): Employer {
            $code = isset($data['employer_code']) && is_string($data['employer_code']) && trim($data['employer_code']) !== ''
                ? Str::upper(trim($data['employer_code']))
                : 'EMP-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));

            /** @var Employer $employer */
            $employer = Employer::query()->create([
                'employer_code' => $code,
                'company_name' => trim((string) $data['company_name']),
                'country' => trim((string) $data['country']),
                'city' => $data['city'] ?? null,
                'industry' => $data['industry'] ?? null,
                'license_number' => $data['license_number'] ?? null,
                'website' => $data['website'] ?? null,
                'address' => $data['address'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'created_by' => $actor?->id,
            ]);

            $contacts = $data['contacts'] ?? [];
            if (is_array($contacts)) {
                foreach ($contacts as $contact) {
                    if (! is_array($contact)) {
                        continue;
                    }
                    $employer->contacts()->create([
                        'tenant_id' => $employer->tenant_id,
                        'name' => trim((string) $contact['name']),
                        'designation' => $contact['designation'] ?? null,
                        'email' => $contact['email'] ?? null,
                        'phone' => $contact['phone'] ?? null,
                        'whatsapp' => $contact['whatsapp'] ?? null,
                        'is_primary' => (bool) ($contact['is_primary'] ?? false),
                    ]);
                }
            }

            return $employer->load('contacts');
        });
    }
}
