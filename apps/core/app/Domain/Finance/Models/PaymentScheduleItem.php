<?php

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Installment line on a candidate receivable payment schedule (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_receivable_id
 * @property int $installment_no
 * @property string $label
 * @property string|null $stage_code
 * @property Carbon $due_date
 * @property string $amount
 * @property string $paid_amount
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentScheduleItem extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'payment_schedule_items';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'candidate_receivable_id',
        'installment_no',
        'label',
        'stage_code',
        'due_date',
        'amount',
        'paid_amount',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'installment_no' => 'integer',
            'due_date' => 'date',
            'amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<CandidateReceivable, $this>
     */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(CandidateReceivable::class, 'candidate_receivable_id');
    }
}
