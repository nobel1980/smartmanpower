<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Models\User;
use App\Support\Crypto\BlindIndexer;
use Illuminate\Support\Str;

final class CreateProcessingTask
{
    public function __construct(
        private readonly BlindIndexer $indexer,
        private readonly FireProcessingAutoTransition $fireAutoTransition,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{task: ProcessingTask, auto_transition: array{fired: bool, to_stage_code: string|null, reason: string|null}}
     */
    public function execute(array $data, ?User $actor = null): array
    {
        $taskType = (string) $data['task_type'];
        $status = isset($data['status']) && is_string($data['status'])
            ? $data['status']
            : ProcessingTaskCatalog::STATUS_PENDING;

        $referenceNo = isset($data['reference_no']) && is_string($data['reference_no']) && trim($data['reference_no']) !== ''
            ? trim($data['reference_no'])
            : null;
        $medicalResult = isset($data['medical_result']) && is_string($data['medical_result']) && trim($data['medical_result']) !== ''
            ? trim($data['medical_result'])
            : null;

        $completedAt = $data['completed_at'] ?? null;
        if ($completedAt === null && in_array($status, ProcessingTaskCatalog::COMPLETION_STATUSES, true)) {
            $completedAt = now()->toDateString();
        }

        /** @var ProcessingTask $task */
        $task = ProcessingTask::query()->create([
            'task_code' => 'PRC-'.now()->format('Ymd').'-'.Str::upper(Str::random(4)),
            'application_id' => (string) $data['application_id'],
            'task_type' => $taskType,
            'status' => $status,
            'title' => isset($data['title']) && is_string($data['title']) && trim($data['title']) !== ''
                ? trim($data['title'])
                : ProcessingTaskCatalog::defaultTitle($taskType),
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'submitted_at' => $data['submitted_at'] ?? null,
            'completed_at' => $completedAt,
            'expires_at' => $data['expires_at'] ?? null,
            'reference_no_encrypted' => $referenceNo,
            'reference_no_last4' => $referenceNo !== null ? $this->indexer->last4($referenceNo) : null,
            'medical_result_encrypted' => $medicalResult,
            'metadata' => isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : [],
            'auto_transition_stage_id' => $data['auto_transition_stage_id'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? null,
            'created_by' => $actor?->id,
            'notes' => $data['notes'] ?? null,
        ]);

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
