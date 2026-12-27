<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Employer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Employer>
 */
class EmployerFactory extends Factory
{
    protected $model = Employer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'employer_code' => 'EMP-'.now()->format('Ymd').'-'.Str::upper(Str::random(4)),
            'company_name' => fake()->company(),
            'country' => fake()->randomElement(['Saudi Arabia', 'UAE', 'Qatar', 'Oman', 'Malaysia']),
            'city' => fake()->city(),
            'industry' => 'Construction',
            'is_active' => true,
        ];
    }
}
