<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature entitlement attached to a subscription plan (platform-level).
 *
 * @property string $id
 * @property string $plan_id
 * @property string $feature_key
 * @property bool $enabled
 * @property int|null $limit_value
 * @property array<string, mixed> $config
 */
class PlanFeature extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'plan_id',
        'feature_key',
        'enabled',
        'limit_value',
        'config',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'limit_value' => 'integer',
            'config' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
