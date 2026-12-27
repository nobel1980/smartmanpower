<?php

namespace App\Domain\Platform\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Subscription plan (platform-level table, NOT RLS-scoped).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string $monthly_price
 * @property string $currency
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'description',
        'monthly_price',
        'currency',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:4',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<PlanFeature, $this>
     */
    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class)->orderBy('feature_key');
    }

    protected static function newFactory(): PlanFactory
    {
        return PlanFactory::new();
    }
}
