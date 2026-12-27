<?php

namespace App\Domain\Processing\Http\Controllers;

use App\Domain\Processing\Actions\CreateProcessingTask;
use App\Domain\Processing\Actions\DeleteProcessingTask;
use App\Domain\Processing\Actions\DownloadProcessingAttachment;
use App\Domain\Processing\Actions\FinalizeProcessingAttachmentUpload;
use App\Domain\Processing\Actions\InitiateProcessingAttachmentUpload;
use App\Domain\Processing\Actions\UpdateProcessingTask;
use App\Domain\Processing\Http\Requests\ListProcessingTasksRequest;
use App\Domain\Processing\Http\Requests\PresignProcessingAttachmentRequest;
use App\Domain\Processing\Http\Requests\StoreProcessingTaskRequest;
use App\Domain\Processing\Http\Requests\UpdateProcessingTaskRequest;
use App\Domain\Processing\Http\Resources\ProcessingTaskDetailResource;
use App\Domain\Processing\Http\Resources\ProcessingTaskResource;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Models\ProcessingTaskAttachment;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ProcessingTaskController extends Controller
{
    public function index(ListProcessingTasksRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ProcessingTask::class);

        $filters = $request->validated();
        $query = ProcessingTask::query()->with([
            'application.candidate',
            'application.demand',
            'application.currentStage',
            'attachments.file',
            'autoTransitionStage',
            'assignee',
        ]);

        foreach (['application_id', 'task_type', 'status'] as $field) {
            if (isset($filters[$field]) && is_string($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $like = '%'.trim($filters['search']).'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('task_code', 'ILIKE', $like)
                    ->orWhere('title', 'ILIKE', $like)
                    ->orWhereHas('application.candidate', static function ($candQuery) use ($like): void {
                        $candQuery->where('full_name', 'ILIKE', $like)
                            ->orWhere('candidate_code', 'ILIKE', $like);
                    });
            });
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;

        return ProcessingTaskResource::collection(
            $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(
        StoreProcessingTaskRequest $request,
        CreateProcessingTask $createTask,
    ): JsonResponse {
        Gate::authorize('create', ProcessingTask::class);

        $actor = $request->user();
        $result = $createTask->execute(
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return response()->json([
            'data' => (new ProcessingTaskDetailResource($result['task']))->resolve($request),
            'auto_transition' => $result['auto_transition'],
        ], Response::HTTP_CREATED);
    }

    public function show(ProcessingTask $task, AuditLogger $auditLogger): ProcessingTaskDetailResource
    {
        Gate::authorize('view', $task);

        $auditLogger->recordViewed($task);

        return new ProcessingTaskDetailResource(
            $task->load([
                'application.candidate',
                'application.demand',
                'application.currentStage',
                'attachments.file',
                'autoTransitionStage',
                'assignee',
            ])
        );
    }

    public function update(
        UpdateProcessingTaskRequest $request,
        ProcessingTask $task,
        UpdateProcessingTask $updateTask,
    ): JsonResponse {
        Gate::authorize('update', $task);

        $actor = $request->user();
        $result = $updateTask->execute(
            $task,
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return response()->json([
            'data' => (new ProcessingTaskDetailResource($result['task']))->resolve($request),
            'auto_transition' => $result['auto_transition'],
        ]);
    }

    public function destroy(ProcessingTask $task, DeleteProcessingTask $deleteTask): Response
    {
        Gate::authorize('delete', $task);

        $deleteTask->execute($task);

        return response()->noContent();
    }

    public function presignAttachment(
        PresignProcessingAttachmentRequest $request,
        ProcessingTask $task,
        InitiateProcessingAttachmentUpload $initiateUpload,
    ): JsonResponse {
        Gate::authorize('manageAttachment', $task);

        $actor = $request->user();
        $result = $initiateUpload->execute(
            $task,
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        $attachment = $result['attachment'];
        $file = $attachment->file;

        return response()->json([
            'data' => [
                'id' => $attachment->id,
                'label' => $attachment->label,
                'file' => $file !== null ? [
                    'id' => $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size_bytes' => $file->size_bytes,
                    'upload_status' => $file->upload_status,
                    'scan_status' => $file->scan_status,
                    'scanned_at' => $file->scanned_at?->toIso8601String(),
                ] : null,
                'can_download' => false,
                'created_at' => $attachment->created_at?->toIso8601String(),
            ],
            'upload' => $result['upload'],
        ], Response::HTTP_CREATED);
    }

    public function finalizeAttachment(
        Request $request,
        ProcessingTask $task,
        ProcessingTaskAttachment $attachment,
        FinalizeProcessingAttachmentUpload $finalizeUpload,
    ): JsonResponse {
        $this->ensureAttachmentBelongsToTask($task, $attachment);
        Gate::authorize('manageAttachment', $task);

        $actor = $request->user();
        $updated = $finalizeUpload->execute($attachment, $actor instanceof User ? $actor : null);
        $file = $updated->file;

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'label' => $updated->label,
                'file' => $file !== null ? [
                    'id' => $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size_bytes' => $file->size_bytes,
                    'upload_status' => $file->upload_status,
                    'scan_status' => $file->scan_status,
                    'scanned_at' => $file->scanned_at?->toIso8601String(),
                ] : null,
                'can_download' => $file !== null && $file->isUploaded() && $file->isScanClean(),
                'created_at' => $updated->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function downloadAttachment(
        Request $request,
        ProcessingTask $task,
        ProcessingTaskAttachment $attachment,
        DownloadProcessingAttachment $downloadAttachment,
    ): Response {
        $this->ensureAttachmentBelongsToTask($task, $attachment);
        Gate::authorize('downloadAttachment', $task);

        /** @var User $actor */
        $actor = $request->user();
        $payload = $downloadAttachment->execute($attachment, $actor);

        return response($payload['content'], Response::HTTP_OK, [
            'Content-Type' => $payload['mime_type'],
            'Content-Disposition' => 'attachment; filename="'.$payload['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Watermark-Applied' => $payload['watermarked'] ? 'true' : 'false',
        ]);
    }

    private function ensureAttachmentBelongsToTask(ProcessingTask $task, ProcessingTaskAttachment $attachment): void
    {
        if ($attachment->processing_task_id !== $task->id) {
            throw new NotFoundHttpException('Attachment not found for this processing task.');
        }
    }
}
