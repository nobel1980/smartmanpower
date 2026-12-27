<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    protected $model = Application::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'application_code' => 'APP-'.now()->format('Ymd').'-'.Str::upper(Str::random(4)),
            'candidate_id' => Candidate::factory(),
            'demand_id' => Demand::factory(),
            'demand_position_id' => fn (array $attrs): string => DemandPosition::factory()->create([
                'tenant_id' => $attrs['tenant_id'],
                'demand_id' => $attrs['demand_id'],
            ])->id,
            'pipeline_definition_id' => function (array $attrs): string {
                /** @var Tenant $tenant */
                $tenant = Tenant::query()->findOrFail((string) $attrs['tenant_id']);

                return app(SeedDefaultPipeline::class)->execute($tenant)->id;
            },
            'current_stage_id' => function (array $attrs): string {
                /** @var Tenant $tenant */
                $tenant = Tenant::query()->findOrFail((string) $attrs['tenant_id']);

                return app(SeedDefaultPipeline::class)->execute($tenant)->stages()->orderBy('position')->firstOrFail()->id;
            },
            'stage_entered_at' => now(),
        ];
    }
}
