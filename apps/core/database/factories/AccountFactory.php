<?php

namespace Database\Factories;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Support\AccountCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        /** @var string $type */
        $type = $this->faker->randomElement(AccountCatalog::TYPES);

        return [
            'code' => (string) $this->faker->unique()->numberBetween(6000, 9999),
            'name' => $this->faker->words(3, true),
            'type' => $type,
            'normal_balance' => AccountCatalog::normalBalanceFor($type),
            'parent_id' => null,
            'currency' => null,
            'is_system' => false,
            'is_active' => true,
            'description' => null,
        ];
    }
}
