<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\FiscalPeriodFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tenant-scoped fiscal period controlling ledger posting locks (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $status
 * @property string|null $locked_by
 * @property Carbon|null $locked_at
 * @property string|null $lock_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class FiscalPeriod extends Model
{
    /** @use HasFactory<FiscalPeriodFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public const STATUS_OPEN = 'open';

    public const STATUS_LOCKED = 'locked';

    protected $table = 'fiscal_periods';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'name',
        'start_date',
        'end_date',
        'status',
        'locked_by',
        'locked_at',
        'lock_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'locked_at' => 'datetime',
        ];
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_LOCKED;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    protected static function newFactory(): FiscalPeriodFactory
    {
        return FiscalPeriodFactory::new();
    }
}
