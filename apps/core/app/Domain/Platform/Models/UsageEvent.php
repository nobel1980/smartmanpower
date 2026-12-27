<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Idempotent raw metered usage event (platform-level, NOT RLS-scoped).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $meter_key
 * @property string $period_month
 * @property int $units
 * @property string|null $idempotency_key
 * @property array<string, mixed> $metadata
 * @property Carbon $recorded_at
 * @property Carbon|null $created_at
 */
class UsageEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'usage_events';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'meter_key',
        'period_month',
        'units',
        'idempotency_key',
        'metadata',
        'recorded_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'units' => 'integer',
            'metadata' => 'array',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
