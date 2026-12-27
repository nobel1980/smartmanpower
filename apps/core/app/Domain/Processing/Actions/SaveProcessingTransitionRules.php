<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Processing\Models\ProcessingTransitionRule;
use App\Domain\Recruitment\Models\PipelineDefinition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class SaveProcessingTransitionRules
{
    /**
     * @param  list<array{task_type: string, trigger_status: string, target_stage_id: string, is_active?: bool}>  $rules
     * @return Collection<int, ProcessingTransitionRule>
     */
    public function execute(PipelineDefinition $pipeline, array $rules): Collection
    {
        return DB::transaction(function () use ($pipeline, $rules): Collection {
            ProcessingTransitionRule::query()
                ->where('pipeline_definition_id', $pipeline->id)
                ->delete();

            foreach ($rules as $rule) {
                ProcessingTransitionRule::query()->create([
                    'tenant_id' => $pipeline->tenant_id,
                    'pipeline_definition_id' => $pipeline->id,
                    'task_type' => $rule['task_type'],
                    'trigger_status' => $rule['trigger_status'],
                    'target_stage_id' => $rule['target_stage_id'],
                    'is_active' => array_key_exists('is_active', $rule) ? (bool) $rule['is_active'] : true,
                ]);
            }

            return ProcessingTransitionRule::query()
                ->with('targetStage')
                ->where('pipeline_definition_id', $pipeline->id)
                ->orderBy('task_type')
                ->orderBy('trigger_status')
                ->get();
        });
    }
}
