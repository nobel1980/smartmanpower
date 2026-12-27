<?php

namespace App\Domain\Recruitment\Models;

use App\Domain\Agency\Models\Branch;
use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Candidate application linking a candidate to a demand position in a pipeline (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_code
 * @property string $candidate_id
 * @property string $demand_id
 * @property string $demand_position_id
 * @property string $pipeline_definition_id
 * @property string $current_stage_id
 * @property string|null $branch_id
 * @property string|null $assigned_to
 * @property string|null $notes
 * @property Carbon $stage_entered_at
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'application_code',
        'candidate_id',
        'demand_id',
        'demand_position_id',
        'pipeline_definition_id',
        'current_stage_id',
        'branch_id',
        'assigned_to',
        'notes',
        'stage_entered_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage_entered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /**
     * @return BelongsTo<Demand, $this>
     */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(Demand::class);
    }

    /**
     * @return BelongsTo<DemandPosition, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(DemandPosition::class, 'demand_position_id');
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
    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'current_stage_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<ApplicationStageHistory, $this>
     */
    public function stageHistory(): HasMany
    {
        return $this->hasMany(ApplicationStageHistory::class)->orderByDesc('moved_at');
    }

    /**
     * @return HasMany<ApplicationTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(ApplicationTask::class)->orderBy('created_at');
    }

    protected static function newFactory(): ApplicationFactory
    {
        return ApplicationFactory::new();
    }
}
