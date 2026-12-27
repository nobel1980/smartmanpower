<?php

namespace App\Domain\Processing\Models;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\ProcessingTaskFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Typed processing task tied to a candidate application (FORCE RLS, encrypted PII).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $task_code
 * @property string $application_id
 * @property string $task_type
 * @property string $status
 * @property string|null $title
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 * @property string|null $reference_no_encrypted
 * @property string|null $reference_no_last4
 * @property string|null $medical_result_encrypted
 * @property array<string, mixed> $metadata
 * @property string|null $auto_transition_stage_id
 * @property string|null $assigned_to
 * @property string|null $created_by
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class ProcessingTask extends Model
{
    /** @use HasFactory<ProcessingTaskFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'task_code',
        'application_id',
        'task_type',
        'status',
        'title',
        'scheduled_at',
        'submitted_at',
        'completed_at',
        'expires_at',
        'reference_no_encrypted',
        'reference_no_last4',
        'medical_result_encrypted',
        'metadata',
        'auto_transition_stage_id',
        'assigned_to',
        'created_by',
        'notes',
    ];

    /** @var list<string> */
    protected $hidden = [
        'reference_no_encrypted',
        'medical_result_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'date',
            'submitted_at' => 'date',
            'completed_at' => 'date',
            'expires_at' => 'date',
            'reference_no_encrypted' => 'encrypted',
            'medical_result_encrypted' => 'encrypted',
            'metadata' => 'array',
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
    public function autoTransitionStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'auto_transition_stage_id');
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
     * @return HasMany<ProcessingTaskAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ProcessingTaskAttachment::class)->orderByDesc('created_at');
    }

    protected static function newFactory(): ProcessingTaskFactory
    {
        return ProcessingTaskFactory::new();
    }
}
