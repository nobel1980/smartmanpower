<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationStageHistory;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CreateApplication
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $actor = null): Application
    {
        $demandId = (string) $data['demand_id'];
        $positionId = (string) $data['demand_position_id'];
        $candidateId = (string) $data['candidate_id'];

        $position = DemandPosition::query()
            ->where('id', $positionId)
            ->where('demand_id', $demandId)
            ->first();

        if ($position === null) {
            throw ValidationException::withMessages([
                'demand_position_id' => ['The selected position does not belong to the specified demand.'],
            ]);
        }

        $duplicate = Application::query()
            ->where('candidate_id', $candidateId)
            ->where('demand_position_id', $positionId)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'candidate_id' => ['This candidate already has an active application for this demand position.'],
            ]);
        }

        $pipeline = isset($data['pipeline_definition_id']) && is_string($data['pipeline_definition_id']) && $data['pipeline_definition_id'] !== ''
            ? PipelineDefinition::query()->findOrFail($data['pipeline_definition_id'])
            : PipelineDefinition::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

        if ($pipeline === null) {
            throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, 'No active recruitment pipeline is configured.');
        }

        $initialStage = $pipeline->stages()->orderBy('position')->first();

        if ($initialStage === null) {
            throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, 'The selected pipeline has no stages.');
        }

        return DB::transaction(function () use ($data, $actor, $candidateId, $demandId, $positionId, $pipeline, $initialStage): Application {
            $now = now();

            /** @var Application $application */
            $application = Application::query()->create([
                'application_code' => 'APP-'.$now->format('Ymd').'-'.Str::upper(Str::random(4)),
                'candidate_id' => $candidateId,
                'demand_id' => $demandId,
                'demand_position_id' => $positionId,
                'pipeline_definition_id' => $pipeline->id,
                'current_stage_id' => $initialStage->id,
                'branch_id' => $data['branch_id'] ?? null,
                'assigned_to' => $data['assigned_to'] ?? null,
                'notes' => $data['notes'] ?? null,
                'stage_entered_at' => $now,
                'created_by' => $actor?->id,
            ]);

            ApplicationStageHistory::query()->create([
                'tenant_id' => $application->tenant_id,
                'application_id' => $application->id,
                'from_stage_id' => null,
                'to_stage_id' => $initialStage->id,
                'transition_id' => null,
                'moved_by' => $actor?->id,
                'note' => isset($data['notes']) && is_string($data['notes']) ? trim($data['notes']) : null,
                'auto_tasks_created' => [],
                'moved_at' => $now,
            ]);

            return $application->load([
                'candidate',
                'demand.employer',
                'position',
                'currentStage',
                'pipeline.stages',
                'stageHistory.fromStage',
                'stageHistory.toStage',
                'stageHistory.mover',
                'tasks',
            ]);
        });
    }
}
