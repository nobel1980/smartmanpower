<?php

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only, tenant-isolated double-entry journal line (NUMERIC(18,4) + CHAR(3) currency).
 *
 * Always create rows exclusively through LedgerService::post() / LedgerService::reverse().
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $journal_entry_id
 * @property string $account_id
 * @property string $currency
 * @property string $debit
 * @property string $credit
 * @property string|null $memo
 * @property int $line_no
 * @property Carbon|null $created_at
 */
class JournalLine extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'journal_lines';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'journal_entry_id',
        'account_id',
        'currency',
        'debit',
        'credit',
        'memo',
        'line_no',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'debit' => 'decimal:4',
            'credit' => 'decimal:4',
            'line_no' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Journal lines are append-only and cannot be modified.');
        });

        static::deleting(function (): never {
            throw new LogicException('Journal lines are append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
