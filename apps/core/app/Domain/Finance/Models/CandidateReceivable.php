<?php

namespace App\Domain\Finance\Models;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Candidate fee receivable backed by double-entry ledger postings (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $receivable_code
 * @property string $candidate_id
 * @property string|null $application_id
 * @property string $total_amount
 * @property string $paid_amount
 * @property string $refunded_amount
 * @property string $currency
 * @property string $status
 * @property Carbon|null $revenue_recognized_at
 * @property string $journal_entry_id
 * @property string|null $recognition_journal_entry_id
 * @property string|null $notes
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CandidateReceivable extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUS_OPEN = 'open';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'candidate_receivables';

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'receivable_code',
        'candidate_id',
        'application_id',
        'total_amount',
        'paid_amount',
        'refunded_amount',
        'currency',
        'status',
        'revenue_recognized_at',
        'journal_entry_id',
        'recognition_journal_entry_id',
        'notes',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'refunded_amount' => 'decimal:4',
            'revenue_recognized_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return HasMany<PaymentScheduleItem, $this>
     */
    public function scheduleItems(): HasMany
    {
        return $this->hasMany(PaymentScheduleItem::class, 'candidate_receivable_id')->orderBy('installment_no');
    }

    /**
     * @return HasMany<CandidateReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(CandidateReceipt::class, 'candidate_receivable_id')->orderByDesc('receipt_date')->orderByDesc('created_at');
    }

    /**
     * @return HasMany<CandidateRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(CandidateRefund::class, 'candidate_receivable_id')->orderByDesc('refund_date')->orderByDesc('created_at');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function recognitionJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'recognition_journal_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
