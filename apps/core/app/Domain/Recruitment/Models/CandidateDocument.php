<?php

namespace App\Domain\Recruitment\Models;

use App\Domain\Agency\Models\StoredFile;
use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\CandidateDocumentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Candidate document linked to a tenant-isolated S3 object (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_id
 * @property string $file_id
 * @property string $document_type
 * @property string|null $title
 * @property string|null $document_number_encrypted
 * @property string|null $document_number_last4
 * @property Carbon|null $issued_at
 * @property Carbon|null $expires_at
 * @property string $verification_status
 * @property string|null $verified_by
 * @property Carbon|null $verified_at
 * @property string|null $rejection_reason
 * @property Carbon|null $last_expiry_reminded_at
 * @property int|null $last_expiry_reminder_days
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class CandidateDocument extends Model
{
    /** @use HasFactory<CandidateDocumentFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'candidate_id',
        'file_id',
        'document_type',
        'title',
        'document_number_encrypted',
        'document_number_last4',
        'issued_at',
        'expires_at',
        'verification_status',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'last_expiry_reminded_at',
        'last_expiry_reminder_days',
        'created_by',
    ];

    /** @var list<string> */
    protected $hidden = [
        'document_number_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_number_encrypted' => 'encrypted',
            'issued_at' => 'date',
            'expires_at' => 'date',
            'verified_at' => 'datetime',
            'last_expiry_reminded_at' => 'datetime',
            'last_expiry_reminder_days' => 'integer',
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
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function expiryStatus(): string
    {
        if ($this->expires_at === null) {
            return 'none';
        }

        $today = Carbon::today();

        if ($this->expires_at->lt($today)) {
            return 'expired';
        }

        $soonDays = (int) config('documents.expiring_soon_days', 30);

        if ($this->expires_at->lte($today->copy()->addDays($soonDays))) {
            return 'expiring_soon';
        }

        return 'valid';
    }

    protected static function newFactory(): CandidateDocumentFactory
    {
        return CandidateDocumentFactory::new();
    }
}
