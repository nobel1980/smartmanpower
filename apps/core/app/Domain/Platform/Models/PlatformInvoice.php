<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Platform subscription invoice (platform-level, NOT RLS-scoped, separate from tenant ledger).
 *
 * @property string $id
 * @property string $invoice_no
 * @property string $tenant_id
 * @property string $subscription_id
 * @property Carbon $billing_period_start
 * @property Carbon $billing_period_end
 * @property string $currency
 * @property string $subtotal_amount
 * @property string $tax_amount
 * @property string $total_amount
 * @property string $paid_amount
 * @property string $status
 * @property Carbon $due_date
 * @property Carbon|null $issued_at
 * @property Carbon|null $paid_at
 * @property string|null $payment_method
 * @property string|null $payment_reference
 * @property string|null $notes
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PlatformInvoice extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_PAID = 'paid';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_VOID = 'void';

    protected $table = 'platform_invoices';

    /** @var list<string> */
    protected $fillable = [
        'invoice_no',
        'tenant_id',
        'subscription_id',
        'billing_period_start',
        'billing_period_end',
        'currency',
        'subtotal_amount',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'status',
        'due_date',
        'issued_at',
        'paid_at',
        'payment_method',
        'payment_reference',
        'notes',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_period_start' => 'date',
            'billing_period_end' => 'date',
            'due_date' => 'date',
            'subtotal_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return HasMany<PlatformInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PlatformInvoiceLine::class, 'platform_invoice_id')->orderBy('line_no');
    }

    /**
     * @return BelongsTo<PlatformUser, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'created_by');
    }
}
