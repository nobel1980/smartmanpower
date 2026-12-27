<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Employer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UpdateEmployer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Employer $employer, array $data): Employer
    {
        return DB::transaction(function () use ($employer, $data): Employer {
            $updates = [];

            foreach (['company_name', 'country', 'city', 'industry', 'license_number', 'website', 'address', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $val = $data[$field];
                    $updates[$field] = is_string($val) ? trim($val) : $val;
                }
            }

            if (isset($data['employer_code']) && is_string($data['employer_code']) && trim($data['employer_code']) !== '') {
                $updates['employer_code'] = Str::upper(trim($data['employer_code']));
            }

            if (array_key_exists('is_active', $data)) {
                $updates['is_active'] = (bool) $data['is_active'];
            }

            if ($updates !== []) {
                $employer->update($updates);
            }

            if (array_key_exists('contacts', $data) && is_array($data['contacts'])) {
                $employer->contacts()->delete();

                foreach ($data['contacts'] as $contact) {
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

            return $employer->fresh(['contacts']) ?? $employer;
        });
    }
}
