<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Line item on a platform subscription invoice (platform-level, NOT RLS-scoped).
 *
 * @property string $id
 * @property string $platform_invoice_id
 * @property string $line_type
 * @property string|null $meter_key
 * @property string $description
 * @property string $quantity
 * @property string $unit_price
 * @property string $amount
 * @property int $line_no
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PlatformInvoiceLine extends Model
{
    use HasUuids;

    public const TYPE_SUBSCRIPTION = 'subscription';

    public const TYPE_USAGE_OVERAGE = 'usage_overage';

    public const TYPE_CREDIT = 'credit';

    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $table = 'platform_invoice_lines';

    /** @var list<string> */
    protected $fillable = [
        'platform_invoice_id',
        'line_type',
        'meter_key',
        'description',
        'quantity',
        'unit_price',
        'amount',
        'line_no',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'amount' => 'decimal:4',
            'line_no' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PlatformInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'platform_invoice_id');
    }
}
