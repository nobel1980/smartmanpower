<?php

namespace App\Domain\Processing\Models;

use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configurable rule mapping (task_type, trigger_status) -> target pipeline stage (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $pipeline_definition_id
 * @property string $task_type
 * @property string $trigger_status
 * @property string $target_stage_id
 * @property bool $is_active
 */
class ProcessingTransitionRule extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'pipeline_definition_id',
        'task_type',
        'trigger_status',
        'target_stage_id',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PipelineDefinition, $this>
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(PipelineDefinition::class, 'pipeline_definition_id');
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function targetStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'target_stage_id');
    }
}
