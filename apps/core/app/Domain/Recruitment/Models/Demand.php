<?php

namespace App\Domain\Recruitment\Models;

use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Models\StoredFile;
use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\DemandFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Overseas recruitment demand / job order (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $demand_code
 * @property string $employer_id
 * @property string|null $branch_id
 * @property string $title
 * @property string $destination_country
 * @property string $status
 * @property Carbon|null $deadline
 * @property string|null $demand_letter_file_id
 * @property string|null $notes
 * @property Carbon|null $status_changed_at
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Demand extends Model
{
    /** @use HasFactory<DemandFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_OPEN = 'open';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_FILLED = 'filled';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_OPEN,
        self::STATUS_ON_HOLD,
        self::STATUS_FILLED,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'demand_code',
        'employer_id',
        'branch_id',
        'title',
        'destination_country',
        'status',
        'deadline',
        'demand_letter_file_id',
        'notes',
        'status_changed_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function demandLetterFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'demand_letter_file_id');
    }

    /**
     * @return HasMany<DemandPosition, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(DemandPosition::class)->orderBy('trade');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function newFactory(): DemandFactory
    {
        return DemandFactory::new();
    }
}
