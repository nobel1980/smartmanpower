<?php

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Allocation line linking a commission payout to an accrued commission (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $commission_payout_id
 * @property string $commission_id
 * @property string $amount
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CommissionPayoutItem extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'commission_payout_items';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'commission_payout_id',
        'commission_id',
        'amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<CommissionPayout, $this>
     */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(CommissionPayout::class, 'commission_payout_id');
    }

    /**
     * @return BelongsTo<Commission, $this>
     */
    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class, 'commission_id');
    }
}
