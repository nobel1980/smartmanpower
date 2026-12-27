<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Models\EmployerContact;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployerContact>
 */
class EmployerContactFactory extends Factory
{
    protected $model = EmployerContact::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'employer_id' => Employer::factory(),
            'name' => fake()->name(),
            'designation' => 'HR Manager',
            'email' => fake()->safeEmail(),
            'phone' => '+96650'.fake()->numerify('#######'),
            'is_primary' => true,
        ];
    }
}
