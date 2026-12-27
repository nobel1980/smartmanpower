<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-tenant AI/WhatsApp quota & overage billing policy (platform-level, NOT RLS-scoped).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $meter_key
 * @property int|null $monthly_limit
 * @property bool $hard_cap
 * @property string $overage_unit_price
 * @property string $currency
 * @property int $warn_threshold_pct
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiQuotaPolicy extends Model
{
    use HasUuids;

    protected $table = 'ai_quota_policies';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'meter_key',
        'monthly_limit',
        'hard_cap',
        'overage_unit_price',
        'currency',
        'warn_threshold_pct',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_limit' => 'integer',
            'hard_cap' => 'boolean',
            'overage_unit_price' => 'decimal:4',
            'warn_threshold_pct' => 'integer',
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
