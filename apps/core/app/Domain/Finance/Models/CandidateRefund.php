<?php

namespace App\Domain\Finance\Models;

use App\Domain\Processing\Models\ProcessingTask;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Candidate refund workflow record (e.g. failed visa / medical unfit) backed by ledger payout (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $refund_no
 * @property string $candidate_receivable_id
 * @property string|null $processing_task_id
 * @property Carbon $refund_date
 * @property string $amount
 * @property string $currency
 * @property string $reason_type
 * @property string $reason
 * @property string $payout_account_id
 * @property string $status
 * @property string|null $journal_entry_id
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $paid_at
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CandidateRefund extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    public const REASON_VISA_FAILED = 'visa_failed';

    public const REASON_MEDICAL_UNFIT = 'medical_unfit';

    public const REASON_CANDIDATE_WITHDREW = 'candidate_withdrew';

    public const REASON_OTHER = 'other';

    /** @var list<string> */
    public const REASON_TYPES = [
        self::REASON_VISA_FAILED,
        self::REASON_MEDICAL_UNFIT,
        self::REASON_CANDIDATE_WITHDREW,
        self::REASON_OTHER,
    ];

    protected $table = 'candidate_refunds';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'refund_no',
        'candidate_receivable_id',
        'processing_task_id',
        'refund_date',
        'amount',
        'currency',
        'reason_type',
        'reason',
        'payout_account_id',
        'status',
        'journal_entry_id',
        'approved_by',
        'approved_at',
        'paid_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'refund_date' => 'date',
            'amount' => 'decimal:4',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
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
     * @return BelongsTo<ProcessingTask, $this>
     */
    public function processingTask(): BelongsTo
    {
        return $this->belongsTo(ProcessingTask::class, 'processing_task_id');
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
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
