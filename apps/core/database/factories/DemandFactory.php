<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\Employer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Demand>
 */
class DemandFactory extends Factory
{
    protected $model = Demand::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'demand_code' => 'DEM-'.now()->format('Ymd').'-'.Str::upper(Str::random(4)),
            'employer_id' => Employer::factory(),
            'title' => fake()->jobTitle().' Recruitment Drive',
            'destination_country' => fake()->randomElement(['Saudi Arabia', 'UAE', 'Qatar', 'Oman']),
            'status' => Demand::STATUS_OPEN,
            'deadline' => now()->addDays(30)->toDateString(),
            'status_changed_at' => now(),
        ];
    }
}
