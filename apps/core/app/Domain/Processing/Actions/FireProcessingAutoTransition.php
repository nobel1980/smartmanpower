<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Models\ProcessingTransitionRule;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Domain\Recruitment\Actions\TransitionApplicationStage;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FireProcessingAutoTransition
{
    public function __construct(private readonly TransitionApplicationStage $transitionStage) {}

    /**
     * Attempts to advance the linked application when a processing task hits a configured trigger.
     * Pipeline validation/role rules are never bypassed; skipped transitions return a reason string
     * so the processing task update remains committed.
     *
     * @return array{fired: bool, to_stage_code: string|null, reason: string|null}
     */
    public function execute(ProcessingTask $task, ?User $actor): array
    {
        if ($actor === null) {
            return ['fired' => false, 'to_stage_code' => null, 'reason' => null];
        }

        $task->loadMissing('application');
        $application = $task->application;

        if ($application === null) {
            return ['fired' => false, 'to_stage_code' => null, 'reason' => null];
        }

        $targetStageId = null;

        if (
            $task->auto_transition_stage_id !== null
            && in_array($task->status, ProcessingTaskCatalog::COMPLETION_STATUSES, true)
        ) {
            $targetStageId = $task->auto_transition_stage_id;
        } else {
            $rule = ProcessingTransitionRule::query()
                ->where('pipeline_definition_id', $application->pipeline_definition_id)
                ->where('task_type', $task->task_type)
                ->where('trigger_status', $task->status)
                ->where('is_active', true)
                ->first();

            $targetStageId = $rule?->target_stage_id;
        }

        if ($targetStageId === null || $application->current_stage_id === $targetStageId) {
            return ['fired' => false, 'to_stage_code' => null, 'reason' => null];
        }

        $targetStage = PipelineStage::query()->find($targetStageId);
        if ($targetStage === null) {
            return ['fired' => false, 'to_stage_code' => null, 'reason' => null];
        }

        try {
            $this->transitionStage->execute(
                $application,
                $targetStageId,
                "Auto-transitioned by processing task {$task->task_code} ({$task->task_type}: {$task->status})",
                $actor,
            );

            return [
                'fired' => true,
                'to_stage_code' => $targetStage->code,
                'reason' => null,
            ];
        } catch (ValidationException|HttpException $e) {
            return [
                'fired' => false,
                'to_stage_code' => null,
                'reason' => $e->getMessage(),
            ];
        }
    }
}
