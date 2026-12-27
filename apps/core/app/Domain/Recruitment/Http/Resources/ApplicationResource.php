<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationStageHistory;
use App\Domain\Recruitment\Models\ApplicationTask;
use App\Domain\Recruitment\Models\StageTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Application
 */
final class ApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $availableTransitions = [];
        if ($this->relationLoaded('pipeline') && $this->pipeline !== null && $this->pipeline->relationLoaded('transitions')) {
            $availableTransitions = $this->pipeline->transitions
                ->filter(fn (StageTransition $t): bool => $t->is_active && $t->from_stage_id === $this->current_stage_id)
                ->map(static fn (StageTransition $t): array => [
                    'id' => $t->id,
                    'to_stage_id' => $t->to_stage_id,
                    'to_stage_name' => $t->toStage?->name,
                    'to_stage_code' => $t->toStage?->code,
                    'to_stage_is_rejection' => $t->toStage !== null && $t->toStage->is_rejection,
                    'required_fields' => $t->required_fields,
                    'required_documents' => $t->required_documents,
                    'require_verified_documents' => $t->require_verified_documents,
                    'allowed_roles' => $t->allowed_roles,
                    'requires_note' => $t->requires_note,
                ])
                ->values()
                ->all();
        }

        $openTasksCount = $this->relationLoaded('tasks')
            ? $this->tasks->where('status', ApplicationTask::STATUS_OPEN)->count()
            : 0;

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'application_code' => $this->application_code,
            'candidate_id' => $this->candidate_id,
            'demand_id' => $this->demand_id,
            'demand_position_id' => $this->demand_position_id,
            'pipeline_definition_id' => $this->pipeline_definition_id,
            'current_stage_id' => $this->current_stage_id,
            'notes' => $this->notes,
            'stage_entered_at' => $this->stage_entered_at->toIso8601String(),
            'open_tasks_count' => $openTasksCount,
            'candidate' => $this->whenLoaded('candidate', function (): ?array {
                return $this->candidate !== null ? [
                    'id' => $this->candidate->id,
                    'candidate_code' => $this->candidate->candidate_code,
                    'full_name' => $this->candidate->full_name,
                    'primary_trade' => $this->candidate->primary_trade,
                    'phone' => $this->candidate->phone,
                    'passport_no_last4' => $this->candidate->passport_no_last4,
                ] : null;
            }),
            'demand' => $this->whenLoaded('demand', function (): ?array {
                return $this->demand !== null ? [
                    'id' => $this->demand->id,
                    'demand_code' => $this->demand->demand_code,
                    'title' => $this->demand->title,
                    'destination_country' => $this->demand->destination_country,
                    'employer_name' => $this->demand->relationLoaded('employer') ? $this->demand->employer?->company_name : null,
                ] : null;
            }),
            'position' => $this->whenLoaded('position', function (): ?array {
                return $this->position !== null ? [
                    'id' => $this->position->id,
                    'trade' => $this->position->trade,
                    'quantity' => $this->position->quantity,
                    'filled_quantity' => $this->position->filled_quantity,
                    'salary_amount' => $this->position->salary_amount,
                    'salary_currency' => $this->position->salary_currency,
                ] : null;
            }),
            'current_stage' => $this->whenLoaded('currentStage', function (): ?array {
                return $this->currentStage !== null ? [
                    'id' => $this->currentStage->id,
                    'name' => $this->currentStage->name,
                    'code' => $this->currentStage->code,
                    'position' => $this->currentStage->position,
                    'is_terminal' => $this->currentStage->is_terminal,
                    'is_rejection' => $this->currentStage->is_rejection,
                    'color' => $this->currentStage->color,
                ] : null;
            }),
            'available_transitions' => $availableTransitions,
            'tasks' => $this->whenLoaded('tasks', fn (): array => $this->tasks->map(
                static fn (ApplicationTask $task): array => [
                    'id' => $task->id,
                    'stage_id' => $task->stage_id,
                    'title' => $task->title,
                    'category' => $task->category,
                    'assigned_role' => $task->assigned_role,
                    'status' => $task->status,
                    'due_at' => $task->due_at?->toIso8601String(),
                    'completed_at' => $task->completed_at?->toIso8601String(),
                ]
            )->values()->all()),
            'stage_history' => $this->whenLoaded('stageHistory', fn (): array => $this->stageHistory->map(
                static fn (ApplicationStageHistory $h): array => [
                    'id' => $h->id,
                    'from_stage_name' => $h->fromStage?->name,
                    'to_stage_name' => $h->toStage?->name,
                    'moved_by_name' => $h->mover?->name,
                    'note' => $h->note,
                    'auto_tasks_created' => $h->auto_tasks_created,
                    'moved_at' => $h->moved_at->toIso8601String(),
                ]
            )->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
