<?php

namespace App\Domain\Finance\Models;

use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Configurable sub-agent commission rule (fixed, percent, per_stage) (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $sub_agent_id
 * @property string|null $demand_id
 * @property string $calculation_type
 * @property string|null $fixed_amount
 * @property string|null $percent_rate
 * @property string $currency
 * @property string|null $trigger_stage_code
 * @property int $priority
 * @property bool $is_active
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CommissionRule extends Model
{
    use BelongsToTenant, HasUuids;

    public const CALC_FIXED = 'fixed';

    public const CALC_PERCENT = 'percent';

    public const CALC_PER_STAGE = 'per_stage';

    /** @var list<string> */
    public const CALCULATION_TYPES = [
        self::CALC_FIXED,
        self::CALC_PERCENT,
        self::CALC_PER_STAGE,
    ];

    protected $table = 'commission_rules';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'name',
        'sub_agent_id',
        'demand_id',
        'calculation_type',
        'fixed_amount',
        'percent_rate',
        'currency',
        'trigger_stage_code',
        'priority',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fixed_amount' => 'decimal:4',
            'percent_rate' => 'decimal:4',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SubAgent, $this>
     */
    public function subAgent(): BelongsTo
    {
        return $this->belongsTo(SubAgent::class, 'sub_agent_id');
    }

    /**
     * @return BelongsTo<Demand, $this>
     */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(Demand::class, 'demand_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
