<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Finance\Actions\EvaluateStageCommissions;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationStageHistory;
use App\Domain\Recruitment\Models\ApplicationTask;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Domain\Recruitment\Models\StageTransition;
use App\Domain\Recruitment\Support\PipelineRuleCatalog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TransitionApplicationStage
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly EvaluateStageCommissions $evaluateStageCommissions,
    ) {}

    public function execute(
        Application $application,
        string $toStageId,
        ?string $note,
        User $actor,
    ): Application {
        $application->loadMissing(['candidate.documents.file', 'currentStage', 'position']);
        $fromStage = $application->currentStage;

        if ($fromStage === null) {
            throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, 'Application has no current stage.');
        }

        if ($fromStage->id === $toStageId) {
            throw ValidationException::withMessages([
                'to_stage_id' => ['Application is already in this stage.'],
            ]);
        }

        $toStage = PipelineStage::query()
            ->where('id', $toStageId)
            ->where('pipeline_definition_id', $application->pipeline_definition_id)
            ->first();

        if ($toStage === null) {
            throw ValidationException::withMessages([
                'to_stage_id' => ['Target stage does not belong to this application pipeline.'],
            ]);
        }

        $transition = StageTransition::query()
            ->where('pipeline_definition_id', $application->pipeline_definition_id)
            ->where('from_stage_id', $fromStage->id)
            ->where('to_stage_id', $toStage->id)
            ->where('is_active', true)
            ->first();

        if ($transition === null) {
            throw ValidationException::withMessages([
                'to_stage_id' => ["Transition from [{$fromStage->name}] to [{$toStage->name}] is not allowed in this pipeline."],
            ]);
        }

        if ($transition->allowed_roles !== [] && ! $actor->hasAnyRole($transition->allowed_roles)) {
            throw new HttpException(
                Response::HTTP_FORBIDDEN,
                'Your role is not permitted to perform this stage transition.'
            );
        }

        $errors = [];
        $candidate = $application->candidate;

        if ($candidate !== null && $transition->required_fields !== []) {
            $missingFields = [];
            foreach ($transition->required_fields as $field) {
                if (! PipelineRuleCatalog::candidateHasField($candidate, $field)) {
                    $missingFields[] = $field;
                }
            }
            if ($missingFields !== []) {
                $errors['required_fields'] = [
                    'Missing required candidate field(s): '.implode(', ', $missingFields).'.',
                ];
            }
        }

        if ($candidate !== null && $transition->required_documents !== []) {
            $missingDocs = [];
            foreach ($transition->required_documents as $docType) {
                $matchingDoc = $candidate->documents->first(function (CandidateDocument $doc) use ($docType, $transition): bool {
                    if ($doc->document_type !== $docType) {
                        return false;
                    }
                    $file = $doc->file;
                    if ($file === null || $file->upload_status !== StoredFile::UPLOAD_UPLOADED || $file->scan_status !== StoredFile::SCAN_CLEAN) {
                        return false;
                    }
                    if ($transition->require_verified_documents && $doc->verification_status !== CandidateDocument::STATUS_VERIFIED) {
                        return false;
                    }

                    return true;
                });

                if ($matchingDoc === null) {
                    $missingDocs[] = $docType;
                }
            }

            if ($missingDocs !== []) {
                $suffix = $transition->require_verified_documents ? ' (must be clean and verified)' : ' (must be uploaded and clean)';
                $errors['required_documents'] = [
                    'Missing required document(s): '.implode(', ', $missingDocs).$suffix.'.',
                ];
            }
        }

        $trimmedNote = $note !== null ? trim($note) : null;
        if ($transition->requires_note && ($trimmedNote === null || $trimmedNote === '')) {
            $errors['note'] = ['A note is required for this stage transition.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($application, $fromStage, $toStage, $transition, $trimmedNote, $actor): Application {
            $now = now();

            $application->update([
                'current_stage_id' => $toStage->id,
                'stage_entered_at' => $now,
            ]);

            $createdTasksSummary = [];
            foreach ($transition->auto_tasks as $taskDef) {
                $dueDays = isset($taskDef['due_days']) ? (int) $taskDef['due_days'] : null;

                /** @var ApplicationTask $task */
                $task = ApplicationTask::query()->create([
                    'tenant_id' => $application->tenant_id,
                    'application_id' => $application->id,
                    'stage_id' => $toStage->id,
                    'title' => (string) $taskDef['title'],
                    'category' => $taskDef['category'] ?? null,
                    'assigned_role' => $taskDef['assigned_role'] ?? null,
                    'status' => ApplicationTask::STATUS_OPEN,
                    'due_at' => $dueDays !== null && $dueDays >= 0 ? $now->copy()->addDays($dueDays) : null,
                    'created_by' => $actor->id,
                ]);

                $createdTasksSummary[] = [
                    'id' => $task->id,
                    'title' => $task->title,
                ];
            }

            ApplicationStageHistory::query()->create([
                'tenant_id' => $application->tenant_id,
                'application_id' => $application->id,
                'from_stage_id' => $fromStage->id,
                'to_stage_id' => $toStage->id,
                'transition_id' => $transition->id,
                'moved_by' => $actor->id,
                'note' => $trimmedNote !== '' ? $trimmedNote : null,
                'auto_tasks_created' => $createdTasksSummary,
                'moved_at' => $now,
            ]);

            $wasDeployed = $fromStage->is_terminal && ! $fromStage->is_rejection;
            $nowDeployed = $toStage->is_terminal && ! $toStage->is_rejection;
            if ($application->position instanceof DemandPosition && $wasDeployed !== $nowDeployed) {
                $newFilled = $nowDeployed
                    ? $application->position->filled_quantity + 1
                    : max(0, $application->position->filled_quantity - 1);
                $application->position->update(['filled_quantity' => $newFilled]);
            }

            $this->auditLogger->record(
                event: 'stage_transitioned',
                auditable: $application,
                before: ['stage' => $fromStage->code],
                after: [
                    'stage' => $toStage->code,
                    'tasks_created' => count($createdTasksSummary),
                ],
                actor: $actor,
            );

            $this->evaluateStageCommissions->execute($application, $toStage, $actor);

            return $application->fresh([
                'candidate',
                'demand.employer',
                'position',
                'currentStage',
                'pipeline.stages',
                'stageHistory.fromStage',
                'stageHistory.toStage',
                'stageHistory.mover',
                'tasks',
            ]) ?? $application;
        });
    }
}
