<?php

namespace App\Domain\Finance\Models;

use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sub-agent commission payout batch backed by a double-entry ledger posting (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $payout_no
 * @property string $sub_agent_id
 * @property Carbon $payout_date
 * @property string $total_amount
 * @property string $currency
 * @property string $paid_amount
 * @property string $paid_currency
 * @property string|null $exchange_rate_id
 * @property string|null $applied_rate
 * @property string $payment_method
 * @property string $payout_account_id
 * @property string|null $reference_no
 * @property string|null $notes
 * @property string $journal_entry_id
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CommissionPayout extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'commission_payouts';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'payout_no',
        'sub_agent_id',
        'payout_date',
        'total_amount',
        'currency',
        'paid_amount',
        'paid_currency',
        'exchange_rate_id',
        'applied_rate',
        'payment_method',
        'payout_account_id',
        'reference_no',
        'notes',
        'journal_entry_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payout_date' => 'date',
            'total_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'applied_rate' => 'decimal:8',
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
     * @return BelongsTo<ExchangeRate, $this>
     */
    public function exchangeRate(): BelongsTo
    {
        return $this->belongsTo(ExchangeRate::class, 'exchange_rate_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payout_account_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return HasMany<CommissionPayoutItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CommissionPayoutItem::class, 'commission_payout_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
