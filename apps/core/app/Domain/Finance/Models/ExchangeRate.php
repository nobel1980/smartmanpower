<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tenant-scoped stored exchange rate (FORCE RLS, NUMERIC(18,8)).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $base_currency
 * @property string $quote_currency
 * @property string $rate
 * @property Carbon $effective_date
 * @property string|null $source
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ExchangeRate extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'exchange_rates';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'base_currency',
        'quote_currency',
        'rate',
        'effective_date',
        'source',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:8',
            'effective_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
