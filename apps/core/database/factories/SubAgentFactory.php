<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\SubAgent;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubAgent>
 */
class SubAgentFactory extends Factory
{
    protected $model = SubAgent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'name' => fake()->name(),
            'code' => 'SA-'.Str::upper(Str::random(5)),
            'phone' => '+88017'.fake()->numerify('########'),
            'email' => fake()->safeEmail(),
            'district' => 'Dhaka',
            'is_active' => true,
        ];
    }
}
