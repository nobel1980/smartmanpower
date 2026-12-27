<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Payment receipt applied to a candidate receivable (FORCE RLS, ledger-driven).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $receipt_no
 * @property string $candidate_receivable_id
 * @property string|null $payment_schedule_item_id
 * @property Carbon $receipt_date
 * @property string $amount
 * @property string $currency
 * @property string $paid_amount
 * @property string $paid_currency
 * @property string|null $exchange_rate_id
 * @property string|null $applied_rate
 * @property string $payment_method
 * @property string $deposit_account_id
 * @property string|null $reference_no
 * @property string|null $notes
 * @property string $journal_entry_id
 * @property string|null $received_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CandidateReceipt extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    public const PAYMENT_METHODS = ['cash', 'bank', 'mobile_banking', 'cheque'];

    protected $table = 'candidate_receipts';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'receipt_no',
        'candidate_receivable_id',
        'payment_schedule_item_id',
        'receipt_date',
        'amount',
        'currency',
        'paid_amount',
        'paid_currency',
        'exchange_rate_id',
        'applied_rate',
        'payment_method',
        'deposit_account_id',
        'reference_no',
        'notes',
        'journal_entry_id',
        'received_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'applied_rate' => 'decimal:8',
        ];
    }

    /**
     * @return BelongsTo<CandidateReceivable, $this>
     */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(CandidateReceivable::class, 'candidate_receivable_id');
    }

    /**
     * @return BelongsTo<PaymentScheduleItem, $this>
     */
    public function scheduleItem(): BelongsTo
    {
        return $this->belongsTo(PaymentScheduleItem::class, 'payment_schedule_item_id');
    }

    /**
     * @return BelongsTo<ExchangeRate, $this>
     */
    public function exchangeRate(): BelongsTo
    {
        return $this->belongsTo(ExchangeRate::class, 'exchange_rate_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function depositAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'deposit_account_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
