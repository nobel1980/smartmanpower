<?php

namespace App\Domain\Recruitment\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ordered stage belonging to a tenant's pipeline definition (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $pipeline_definition_id
 * @property string $name
 * @property string $code
 * @property int $position
 * @property bool $is_terminal
 * @property string|null $color
 * @property bool $is_rejection
 */
class PipelineStage extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'pipeline_definition_id',
        'name',
        'code',
        'position',
        'is_terminal',
        'color',
        'is_rejection',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_terminal' => 'boolean',
            'is_rejection' => 'boolean',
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
     * @return HasMany<StageTransition, $this>
     */
    public function outgoingTransitions(): HasMany
    {
        return $this->hasMany(StageTransition::class, 'from_stage_id');
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'current_stage_id');
    }
}
