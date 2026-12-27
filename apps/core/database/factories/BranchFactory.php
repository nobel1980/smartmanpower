<?php

namespace Database\Factories;

use App\Domain\Agency\Models\Branch;
use App\Domain\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'name' => fake()->city().' Branch',
            'code' => Str::upper(Str::random(6)),
            'city' => fake()->city(),
            'is_active' => true,
        ];
    }
}
