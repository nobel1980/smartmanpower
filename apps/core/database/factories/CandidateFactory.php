<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Candidate;
use App\Support\Crypto\BlindIndexer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Candidate>
 */
class CandidateFactory extends Factory
{
    protected $model = Candidate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $phone = '017'.fake()->numerify('########');
        $indexer = app(BlindIndexer::class);

        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'candidate_code' => 'CND-'.now()->format('Ymd').'-'.Str::upper(Str::random(4)),
            'full_name' => fake()->name(),
            'gender' => fake()->randomElement(['male', 'female']),
            'nationality' => 'Bangladeshi',
            'primary_trade' => fake()->randomElement(['Electrician', 'Plumber', 'Driver', 'Mason', 'Welder']),
            'phone' => $phone,
            'phone_normalized' => $indexer->normalizePhone($phone),
            'district' => 'Dhaka',
        ];
    }
}
