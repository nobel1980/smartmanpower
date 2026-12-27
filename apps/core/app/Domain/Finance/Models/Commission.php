<?php

namespace App\Domain\Finance\Models;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Accrued sub-agent commission payable backed by ledger entries (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $commission_code
 * @property string $sub_agent_id
 * @property string $candidate_id
 * @property string|null $application_id
 * @property string|null $commission_rule_id
 * @property string|null $stage_code
 * @property string $amount
 * @property string $paid_amount
 * @property string $currency
 * @property string $status
 * @property string $accrual_journal_entry_id
 * @property string|null $reversal_journal_entry_id
 * @property string|null $notes
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Commission extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUS_ACCRUED = 'accrued';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_REVERSED = 'reversed';

    protected $table = 'commissions';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'commission_code',
        'sub_agent_id',
        'candidate_id',
        'application_id',
        'commission_rule_id',
        'stage_code',
        'amount',
        'paid_amount',
        'currency',
        'status',
        'accrual_journal_entry_id',
        'reversal_journal_entry_id',
        'notes',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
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
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    /**
     * @return BelongsTo<CommissionRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class, 'commission_rule_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function accrualJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'accrual_journal_entry_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    /**
     * @return HasMany<CommissionPayoutItem, $this>
     */
    public function payoutItems(): HasMany
    {
        return $this->hasMany(CommissionPayoutItem::class, 'commission_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
