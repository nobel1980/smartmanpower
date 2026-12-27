<?php

namespace App\Domain\Recruitment\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable history entry recording each stage movement for an application (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string|null $from_stage_id
 * @property string $to_stage_id
 * @property string|null $transition_id
 * @property string|null $moved_by
 * @property string|null $note
 * @property list<array{id: string, title: string}> $auto_tasks_created
 * @property Carbon $moved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ApplicationStageHistory extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'application_stage_history';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'application_id',
        'from_stage_id',
        'to_stage_id',
        'transition_id',
        'moved_by',
        'note',
        'auto_tasks_created',
        'moved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auto_tasks_created' => 'array',
            'moved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function mover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moved_by');
    }
}
