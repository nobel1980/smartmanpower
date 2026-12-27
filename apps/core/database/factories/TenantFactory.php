<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'status' => Tenant::STATUS_ACTIVE,
            'settings' => [],
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => [
            'status' => Tenant::STATUS_SUSPENDED,
        ]);
    }
}
