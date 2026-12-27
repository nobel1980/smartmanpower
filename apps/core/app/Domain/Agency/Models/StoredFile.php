<?php

namespace App\Domain\Agency\Models;

use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\StoredFileFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tenant-isolated object storage metadata (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $disk
 * @property string $storage_key
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $sha256
 * @property string $upload_status
 * @property string $scan_status
 * @property string|null $scan_engine
 * @property string|null $scan_message
 * @property Carbon|null $scanned_at
 * @property string|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    public const UPLOAD_PENDING = 'pending_upload';

    public const UPLOAD_UPLOADED = 'uploaded';

    public const UPLOAD_FAILED = 'failed';

    public const SCAN_PENDING = 'pending';

    public const SCAN_SCANNING = 'scanning';

    public const SCAN_CLEAN = 'clean';

    public const SCAN_INFECTED = 'infected';

    public const SCAN_ERROR = 'scan_error';

    protected $table = 'files';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'disk',
        'storage_key',
        'original_name',
        'mime_type',
        'size_bytes',
        'sha256',
        'upload_status',
        'scan_status',
        'scan_engine',
        'scan_message',
        'scanned_at',
        'uploaded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'scanned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isUploaded(): bool
    {
        return $this->upload_status === self::UPLOAD_UPLOADED;
    }

    public function isScanClean(): bool
    {
        return $this->scan_status === self::SCAN_CLEAN;
    }

    public function isInfected(): bool
    {
        return $this->scan_status === self::SCAN_INFECTED;
    }

    protected static function newFactory(): StoredFileFactory
    {
        return StoredFileFactory::new();
    }
}
