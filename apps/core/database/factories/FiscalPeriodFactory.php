<?php

namespace Database\Factories;

use App\Domain\Finance\Models\FiscalPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FiscalPeriod>
 */
class FiscalPeriodFactory extends Factory
{
    protected $model = FiscalPeriod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => sprintf('FY-%s-%s', $this->faker->year(), $this->faker->unique()->numerify('##')),
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'status' => FiscalPeriod::STATUS_OPEN,
            'locked_by' => null,
            'locked_at' => null,
            'lock_reason' => null,
        ];
    }
}
