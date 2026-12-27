<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Processing\Models\ProcessingTransitionRule;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Support\Tenancy\TenantContext;

/**
 * Idempotently seeds default editable processing -> pipeline auto-transition rules.
 */
final class SeedDefaultProcessingRules
{
    /** @var list<array{task_type: string, trigger_status: string, target_stage_code: string}> */
    private const DEFAULT_RULES = [
        [
            'task_type' => ProcessingTaskCatalog::TYPE_GAMCA_MEDICAL,
            'trigger_status' => ProcessingTaskCatalog::STATUS_PASSED,
            'target_stage_code' => 'visa_processing',
        ],
        [
            'task_type' => ProcessingTaskCatalog::TYPE_VISA_APPLICATION,
            'trigger_status' => ProcessingTaskCatalog::STATUS_APPROVED,
            'target_stage_code' => 'bmet_clearance',
        ],
        [
            'task_type' => ProcessingTaskCatalog::TYPE_BMET_CLEARANCE,
            'trigger_status' => ProcessingTaskCatalog::STATUS_APPROVED,
            'target_stage_code' => 'ticketed',
        ],
        [
            'task_type' => ProcessingTaskCatalog::TYPE_FLIGHT_TICKET,
            'trigger_status' => ProcessingTaskCatalog::STATUS_ISSUED,
            'target_stage_code' => 'deployed',
        ],
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function execute(Tenant $tenant): void
    {
        $this->tenantContext->runAs($tenant, function () use ($tenant): void {
            $pipeline = PipelineDefinition::query()
                ->with('stages')
                ->where('is_default', true)
                ->first();

            if ($pipeline === null) {
                return;
            }

            if (ProcessingTransitionRule::query()->where('pipeline_definition_id', $pipeline->id)->exists()) {
                return;
            }

            $stageByCode = $pipeline->stages->keyBy('code');

            foreach (self::DEFAULT_RULES as $rule) {
                $targetStage = $stageByCode->get($rule['target_stage_code']);
                if ($targetStage === null) {
                    continue;
                }

                ProcessingTransitionRule::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'pipeline_definition_id' => $pipeline->id,
                        'task_type' => $rule['task_type'],
                        'trigger_status' => $rule['trigger_status'],
                    ],
                    [
                        'target_stage_id' => $targetStage->id,
                        'is_active' => true,
                    ]
                );
            }
        });
    }
}
