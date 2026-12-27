<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        /** @var string $name */
        $name = fake()->unique()->words(2, true);

        return [
            'code' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => ucwords($name),
            'description' => fake()->sentence(),
            'monthly_price' => '4999.0000',
            'currency' => 'BDT',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
