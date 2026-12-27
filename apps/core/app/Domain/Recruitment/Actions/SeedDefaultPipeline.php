<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Support\Tenancy\TenantContext;

/**
 * Idempotently seeds a default editable Bangladesh overseas recruitment pipeline
 * for a newly onboarded agency. Agencies may rename, reorder, or add stages later.
 */
final class SeedDefaultPipeline
{
    /** @var list<array{name: string, code: string, position: int, is_terminal: bool}> */
    private const DEFAULT_STAGES = [
        ['name' => 'Applied', 'code' => 'applied', 'position' => 1, 'is_terminal' => false],
        ['name' => 'Shortlisted', 'code' => 'shortlisted', 'position' => 2, 'is_terminal' => false],
        ['name' => 'Interview', 'code' => 'interview', 'position' => 3, 'is_terminal' => false],
        ['name' => 'Selected', 'code' => 'selected', 'position' => 4, 'is_terminal' => false],
        ['name' => 'Medical', 'code' => 'medical', 'position' => 5, 'is_terminal' => false],
        ['name' => 'Visa Processing', 'code' => 'visa_processing', 'position' => 6, 'is_terminal' => false],
        ['name' => 'BMET Clearance', 'code' => 'bmet_clearance', 'position' => 7, 'is_terminal' => false],
        ['name' => 'Ticketed', 'code' => 'ticketed', 'position' => 8, 'is_terminal' => false],
        ['name' => 'Deployed', 'code' => 'deployed', 'position' => 9, 'is_terminal' => true],
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function execute(Tenant $tenant): PipelineDefinition
    {
        return $this->tenantContext->runAs($tenant, function () use ($tenant): PipelineDefinition {
            /** @var PipelineDefinition $definition */
            $definition = PipelineDefinition::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'slug' => 'default-overseas',
                ],
                [
                    'name' => 'Overseas Recruitment Pipeline',
                    'is_default' => true,
                    'is_active' => true,
                ]
            );

            foreach (self::DEFAULT_STAGES as $stage) {
                PipelineStage::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'pipeline_definition_id' => $definition->id,
                        'code' => $stage['code'],
                    ],
                    [
                        'name' => $stage['name'],
                        'position' => $stage['position'],
                        'is_terminal' => $stage['is_terminal'],
                    ]
                );
            }

            return $definition->load('stages');
        });
    }
}
