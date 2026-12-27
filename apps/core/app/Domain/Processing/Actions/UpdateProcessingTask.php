<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Models\User;
use App\Support\Crypto\BlindIndexer;

final class UpdateProcessingTask
{
    public function __construct(
        private readonly BlindIndexer $indexer,
        private readonly FireProcessingAutoTransition $fireAutoTransition,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{task: ProcessingTask, auto_transition: array{fired: bool, to_stage_code: string|null, reason: string|null}}
     */
    public function execute(ProcessingTask $task, array $data, ?User $actor = null): array
    {
        $updates = [];
        $previousStatus = $task->status;

        foreach (['task_type', 'status', 'title', 'scheduled_at', 'submitted_at', 'completed_at', 'expires_at', 'auto_transition_stage_id', 'assigned_to', 'notes'] as $field) {
            if (array_key_exists($field, $data)) {
                $val = $data[$field];
                $updates[$field] = is_string($val) ? trim($val) : $val;
            }
        }

        if (array_key_exists('metadata', $data) && is_array($data['metadata'])) {
            $updates['metadata'] = $data['metadata'];
        }

        if (array_key_exists('reference_no', $data)) {
            $rawRef = is_string($data['reference_no']) ? trim($data['reference_no']) : '';
            $updates['reference_no_encrypted'] = $rawRef !== '' ? $rawRef : null;
            $updates['reference_no_last4'] = $rawRef !== '' ? $this->indexer->last4($rawRef) : null;
        }

        if (array_key_exists('medical_result', $data)) {
            $rawMed = is_string($data['medical_result']) ? trim($data['medical_result']) : '';
            $updates['medical_result_encrypted'] = $rawMed !== '' ? $rawMed : null;
        }

        $nextStatus = isset($updates['status']) && is_string($updates['status']) ? $updates['status'] : $previousStatus;
        if (
            $nextStatus !== $previousStatus
            && in_array($nextStatus, ProcessingTaskCatalog::COMPLETION_STATUSES, true)
            && ! array_key_exists('completed_at', $updates)
            && $task->completed_at === null
        ) {
            $updates['completed_at'] = now()->toDateString();
        }

        if ($updates !== []) {
            $task->update($updates);
        }

        $autoResult = $this->fireAutoTransition->execute($task, $actor);

        return [
            'task' => $task->fresh([
                'application.candidate',
                'application.demand',
                'application.currentStage',
                'attachments.file',
                'autoTransitionStage',
                'assignee',
            ]) ?? $task,
            'auto_transition' => $autoResult,
        ];
    }
}
