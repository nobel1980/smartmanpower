<?php

namespace App\Domain\Processing\Http\Resources;

use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Models\ProcessingTaskAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Safe list representation: masks reference_no to last4 and omits medical_result.
 *
 * @mixin ProcessingTask
 */
class ProcessingTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'task_code' => $this->task_code,
            'application_id' => $this->application_id,
            'task_type' => $this->task_type,
            'status' => $this->status,
            'title' => $this->title,
            'scheduled_at' => $this->scheduled_at?->toDateString(),
            'submitted_at' => $this->submitted_at?->toDateString(),
            'completed_at' => $this->completed_at?->toDateString(),
            'expires_at' => $this->expires_at?->toDateString(),
            'reference_no_last4' => $this->reference_no_last4,
            'metadata' => $this->metadata,
            'auto_transition_stage_id' => $this->auto_transition_stage_id,
            'auto_transition_stage' => $this->whenLoaded('autoTransitionStage', function (): ?array {
                return $this->autoTransitionStage !== null ? [
                    'id' => $this->autoTransitionStage->id,
                    'name' => $this->autoTransitionStage->name,
                    'code' => $this->autoTransitionStage->code,
                ] : null;
            }),
            'assigned_to' => $this->assigned_to,
            'assignee' => $this->whenLoaded('assignee', function (): ?array {
                return $this->assignee !== null ? [
                    'id' => $this->assignee->id,
                    'name' => $this->assignee->name,
                ] : null;
            }),
            'application' => $this->whenLoaded('application', function (): ?array {
                if ($this->application === null) {
                    return null;
                }

                return [
                    'id' => $this->application->id,
                    'application_code' => $this->application->application_code,
                    'candidate' => $this->application->relationLoaded('candidate') && $this->application->candidate !== null
                        ? [
                            'id' => $this->application->candidate->id,
                            'candidate_code' => $this->application->candidate->candidate_code,
                            'full_name' => $this->application->candidate->full_name,
                        ]
                        : null,
                    'demand' => $this->application->relationLoaded('demand') && $this->application->demand !== null
                        ? [
                            'id' => $this->application->demand->id,
                            'demand_code' => $this->application->demand->demand_code,
                            'title' => $this->application->demand->title,
                        ]
                        : null,
                    'current_stage' => $this->application->relationLoaded('currentStage') && $this->application->currentStage !== null
                        ? [
                            'id' => $this->application->currentStage->id,
                            'name' => $this->application->currentStage->name,
                            'code' => $this->application->currentStage->code,
                        ]
                        : null,
                ];
            }),
            'attachments' => $this->whenLoaded('attachments', fn (): array => $this->attachments->map(
                static function (ProcessingTaskAttachment $att): array {
                    $file = $att->relationLoaded('file') ? $att->file : null;

                    return [
                        'id' => $att->id,
                        'label' => $att->label,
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
                        'created_at' => $att->created_at?->toIso8601String(),
                    ];
                }
            )->values()->all()),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
