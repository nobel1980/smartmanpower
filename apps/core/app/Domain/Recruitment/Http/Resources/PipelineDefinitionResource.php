<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Domain\Recruitment\Models\StageTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PipelineDefinition
 */
final class PipelineDefinitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'stages' => $this->whenLoaded('stages', fn (): array => $this->stages->map(
                static fn (PipelineStage $stage): array => [
                    'id' => $stage->id,
                    'name' => $stage->name,
                    'code' => $stage->code,
                    'position' => $stage->position,
                    'is_terminal' => $stage->is_terminal,
                    'is_rejection' => $stage->is_rejection,
                    'color' => $stage->color,
                ]
            )->values()->all()),
            'transitions' => $this->whenLoaded('transitions', fn (): array => $this->transitions->map(
                static fn (StageTransition $t): array => [
                    'id' => $t->id,
                    'from_stage_id' => $t->from_stage_id,
                    'from_stage_code' => $t->fromStage?->code,
                    'to_stage_id' => $t->to_stage_id,
                    'to_stage_code' => $t->toStage?->code,
                    'required_fields' => $t->required_fields,
                    'required_documents' => $t->required_documents,
                    'require_verified_documents' => $t->require_verified_documents,
                    'allowed_roles' => $t->allowed_roles,
                    'auto_tasks' => $t->auto_tasks,
                    'requires_note' => $t->requires_note,
                    'is_active' => $t->is_active,
                ]
            )->values()->all()),
        ];
    }
}
