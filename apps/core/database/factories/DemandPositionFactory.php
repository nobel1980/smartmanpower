<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemandPosition>
 */
class DemandPositionFactory extends Factory
{
    protected $model = DemandPosition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'demand_id' => Demand::factory(),
            'trade' => fake()->randomElement(['Electrician', 'Plumber', 'Welder', 'Mason']),
            'quantity' => 10,
            'filled_quantity' => 0,
            'salary_amount' => '1800.0000',
            'salary_currency' => 'SAR',
            'gender_requirement' => 'male',
            'min_age' => 21,
            'max_age' => 42,
            'min_experience_years' => 2,
            'food_provided' => true,
            'accommodation_provided' => true,
            'overtime_provided' => true,
        ];
    }
}
