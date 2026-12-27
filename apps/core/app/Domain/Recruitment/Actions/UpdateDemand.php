<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Demand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UpdateDemand
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Demand $demand, array $data): Demand
    {
        return DB::transaction(function () use ($demand, $data): Demand {
            $updates = [];

            foreach (['employer_id', 'branch_id', 'title', 'destination_country', 'deadline', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $val = $data[$field];
                    $updates[$field] = is_string($val) ? trim($val) : $val;
                }
            }

            if (isset($data['demand_code']) && is_string($data['demand_code']) && trim($data['demand_code']) !== '') {
                $updates['demand_code'] = Str::upper(trim($data['demand_code']));
            }

            if (isset($data['status']) && is_string($data['status']) && $data['status'] !== $demand->status) {
                $updates['status'] = $data['status'];
                $updates['status_changed_at'] = now();
            }

            if ($updates !== []) {
                $demand->update($updates);
            }

            if (array_key_exists('positions', $data) && is_array($data['positions'])) {
                $demand->positions()->delete();

                foreach ($data['positions'] as $pos) {
                    if (! is_array($pos)) {
                        continue;
                    }
                    $rawAmount = (string) $pos['salary_amount'];
                    $salaryAmount = is_numeric($rawAmount) ? bcadd($rawAmount, '0', 4) : '0.0000';

                    $demand->positions()->create([
                        'tenant_id' => $demand->tenant_id,
                        'trade' => trim((string) $pos['trade']),
                        'quantity' => (int) $pos['quantity'],
                        'filled_quantity' => isset($pos['filled_quantity']) ? (int) $pos['filled_quantity'] : 0,
                        'salary_amount' => $salaryAmount,
                        'salary_currency' => Str::upper(trim((string) $pos['salary_currency'])),
                        'gender_requirement' => isset($pos['gender_requirement']) && is_string($pos['gender_requirement']) ? $pos['gender_requirement'] : 'any',
                        'min_age' => isset($pos['min_age']) ? (int) $pos['min_age'] : null,
                        'max_age' => isset($pos['max_age']) ? (int) $pos['max_age'] : null,
                        'min_experience_years' => isset($pos['min_experience_years']) ? (int) $pos['min_experience_years'] : null,
                        'education_requirement' => $pos['education_requirement'] ?? null,
                        'food_provided' => (bool) ($pos['food_provided'] ?? false),
                        'accommodation_provided' => (bool) ($pos['accommodation_provided'] ?? false),
                        'overtime_provided' => (bool) ($pos['overtime_provided'] ?? false),
                        'deadline' => $pos['deadline'] ?? null,
                        'requirements_notes' => $pos['requirements_notes'] ?? null,
                    ]);
                }
            }

            return $demand->fresh(['employer.contacts', 'branch', 'positions', 'demandLetterFile']) ?? $demand;
        });
    }
}
