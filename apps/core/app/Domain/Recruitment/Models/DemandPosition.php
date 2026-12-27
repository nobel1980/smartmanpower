<?php

namespace App\Domain\Recruitment\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\DemandPositionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Job position within a demand (salary stored as NUMERIC(18,4) + currency, FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $demand_id
 * @property string $trade
 * @property int $quantity
 * @property int $filled_quantity
 * @property string $salary_amount
 * @property string $salary_currency
 * @property string $gender_requirement
 * @property int|null $min_age
 * @property int|null $max_age
 * @property int|null $min_experience_years
 * @property string|null $education_requirement
 * @property bool $food_provided
 * @property bool $accommodation_provided
 * @property bool $overtime_provided
 * @property Carbon|null $deadline
 * @property string|null $requirements_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DemandPosition extends Model
{
    /** @use HasFactory<DemandPositionFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'demand_id',
        'trade',
        'quantity',
        'filled_quantity',
        'salary_amount',
        'salary_currency',
        'gender_requirement',
        'min_age',
        'max_age',
        'min_experience_years',
        'education_requirement',
        'food_provided',
        'accommodation_provided',
        'overtime_provided',
        'deadline',
        'requirements_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'filled_quantity' => 'integer',
            'salary_amount' => 'decimal:4',
            'min_age' => 'integer',
            'max_age' => 'integer',
            'min_experience_years' => 'integer',
            'food_provided' => 'boolean',
            'accommodation_provided' => 'boolean',
            'overtime_provided' => 'boolean',
            'deadline' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Demand, $this>
     */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(Demand::class);
    }

    protected static function newFactory(): DemandPositionFactory
    {
        return DemandPositionFactory::new();
    }
}
