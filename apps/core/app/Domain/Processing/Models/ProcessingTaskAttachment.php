<?php

namespace App\Domain\Processing\Models;

use App\Domain\Agency\Models\StoredFile;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Signed S3 file attachment linked to a processing task (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $processing_task_id
 * @property string $file_id
 * @property string|null $label
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ProcessingTaskAttachment extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'processing_task_id',
        'file_id',
        'label',
        'created_by',
    ];

    /**
     * @return BelongsTo<ProcessingTask, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(ProcessingTask::class, 'processing_task_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
