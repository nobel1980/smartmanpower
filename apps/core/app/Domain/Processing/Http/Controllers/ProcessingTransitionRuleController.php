<?php

namespace App\Domain\Processing\Http\Controllers;

use App\Domain\Processing\Actions\SaveProcessingTransitionRules;
use App\Domain\Processing\Http\Requests\SaveProcessingTransitionRulesRequest;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Models\ProcessingTransitionRule;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ProcessingTransitionRuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProcessingTask::class);

        $pipelineId = $request->query('pipeline_definition_id');
        $query = ProcessingTransitionRule::query()->with('targetStage');

        if (is_string($pipelineId) && $pipelineId !== '') {
            $query->where('pipeline_definition_id', $pipelineId);
        }

        $rules = $query->orderBy('task_type')->orderBy('trigger_status')->get();

        return response()->json([
            'data' => $rules->map(static fn (ProcessingTransitionRule $rule): array => [
                'id' => $rule->id,
                'pipeline_definition_id' => $rule->pipeline_definition_id,
                'task_type' => $rule->task_type,
                'trigger_status' => $rule->trigger_status,
                'target_stage_id' => $rule->target_stage_id,
                'target_stage_name' => $rule->targetStage?->name,
                'target_stage_code' => $rule->targetStage?->code,
                'is_active' => $rule->is_active,
            ])->values()->all(),
        ]);
    }

    public function update(
        SaveProcessingTransitionRulesRequest $request,
        SaveProcessingTransitionRules $saveRules,
    ): JsonResponse {
        Gate::authorize('manageRules', ProcessingTask::class);

        /** @var PipelineDefinition $pipeline */
        $pipeline = PipelineDefinition::query()->findOrFail((string) $request->validated('pipeline_definition_id'));
        /** @var list<array{task_type: string, trigger_status: string, target_stage_id: string, is_active?: bool}> $rulesInput */
        $rulesInput = $request->validated('rules');

        $rules = $saveRules->execute($pipeline, $rulesInput);

        return response()->json([
            'data' => $rules->map(static fn (ProcessingTransitionRule $rule): array => [
                'id' => $rule->id,
                'pipeline_definition_id' => $rule->pipeline_definition_id,
                'task_type' => $rule->task_type,
                'trigger_status' => $rule->trigger_status,
                'target_stage_id' => $rule->target_stage_id,
                'target_stage_name' => $rule->targetStage?->name,
                'target_stage_code' => $rule->targetStage?->code,
                'is_active' => $rule->is_active,
            ])->values()->all(),
        ]);
    }
}
