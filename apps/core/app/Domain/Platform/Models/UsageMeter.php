<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aggregated monthly usage meter per tenant (platform-level, NOT RLS-scoped).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $meter_key
 * @property string $period_month
 * @property int $used_units
 * @property int|null $quota_limit
 * @property int $overage_units
 * @property Carbon|null $last_recorded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsageMeter extends Model
{
    use HasUuids;

    protected $table = 'usage_meters';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'meter_key',
        'period_month',
        'used_units',
        'quota_limit',
        'overage_units',
        'last_recorded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'used_units' => 'integer',
            'quota_limit' => 'integer',
            'overage_units' => 'integer',
            'last_recorded_at' => 'datetime',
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
