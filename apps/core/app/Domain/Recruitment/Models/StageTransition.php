<?php

namespace App\Domain\Recruitment\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configurable rule governing a directed stage transition (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $pipeline_definition_id
 * @property string $from_stage_id
 * @property string $to_stage_id
 * @property list<string> $required_fields
 * @property list<string> $required_documents
 * @property bool $require_verified_documents
 * @property list<string> $allowed_roles
 * @property list<array{title: string, category?: string|null, due_days?: int|null, assigned_role?: string|null}> $auto_tasks
 * @property bool $requires_note
 * @property bool $is_active
 */
class StageTransition extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'pipeline_definition_id',
        'from_stage_id',
        'to_stage_id',
        'required_fields',
        'required_documents',
        'require_verified_documents',
        'allowed_roles',
        'auto_tasks',
        'requires_note',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required_fields' => 'array',
            'required_documents' => 'array',
            'require_verified_documents' => 'boolean',
            'allowed_roles' => 'array',
            'auto_tasks' => 'array',
            'requires_note' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PipelineDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(PipelineDefinition::class, 'pipeline_definition_id');
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'from_stage_id');
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function toStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'to_stage_id');
    }
}
