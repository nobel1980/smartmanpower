<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Demand;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateDemand
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $actor = null): Demand
    {
        return DB::transaction(function () use ($data, $actor): Demand {
            $code = isset($data['demand_code']) && is_string($data['demand_code']) && trim($data['demand_code']) !== ''
                ? Str::upper(trim($data['demand_code']))
                : 'DEM-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));

            /** @var Demand $demand */
            $demand = Demand::query()->create([
                'demand_code' => $code,
                'employer_id' => (string) $data['employer_id'],
                'branch_id' => $data['branch_id'] ?? null,
                'title' => trim((string) $data['title']),
                'destination_country' => trim((string) $data['destination_country']),
                'status' => isset($data['status']) && is_string($data['status']) ? $data['status'] : Demand::STATUS_DRAFT,
                'deadline' => $data['deadline'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status_changed_at' => now(),
                'created_by' => $actor?->id,
            ]);

            $positions = $data['positions'] ?? [];
            if (is_array($positions)) {
                foreach ($positions as $pos) {
                    if (! is_array($pos)) {
                        continue;
                    }
                    $this->createPosition($demand, $pos);
                }
            }

            return $demand->load(['employer.contacts', 'branch', 'positions', 'demandLetterFile']);
        });
    }

    /**
     * @param  array<string, mixed>  $pos
     */
    private function createPosition(Demand $demand, array $pos): void
    {
        $rawAmount = (string) $pos['salary_amount'];
        $salaryAmount = is_numeric($rawAmount) ? bcadd($rawAmount, '0', 4) : '0.0000';

        $demand->positions()->create([
            'tenant_id' => $demand->tenant_id,
            'trade' => trim((string) $pos['trade']),
            'quantity' => (int) $pos['quantity'],
            'filled_quantity' => 0,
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
