<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only, tenant-isolated double-entry journal header.
 *
 * Immutability is enforced in three layers:
 *   1. Eloquent model events throw LogicException on update/delete.
 *   2. PostgreSQL runtime role has UPDATE and DELETE revoked.
 *   3. PostgreSQL trigger app.forbid_mutation() blocks UPDATE/DELETE even for the owner role.
 *
 * Always create rows exclusively through LedgerService::post() / LedgerService::reverse().
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $entry_no
 * @property Carbon $entry_date
 * @property string $description
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property string|null $reverses_entry_id
 * @property string|null $idempotency_key
 * @property string|null $posted_by
 * @property Carbon $posted_at
 * @property Carbon|null $created_at
 */
class JournalEntry extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'journal_entries';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'entry_no',
        'entry_date',
        'description',
        'reference_type',
        'reference_id',
        'reverses_entry_id',
        'idempotency_key',
        'posted_by',
        'posted_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'posted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Journal entries are append-only and cannot be modified.');
        });

        static::deleting(function (): never {
            throw new LogicException('Journal entries are append-only and cannot be deleted.');
        });
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'journal_entry_id')->orderBy('line_no');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversesEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_entry_id');
    }

    /**
     * @return HasOne<JournalEntry, $this>
     */
    public function reversedByEntry(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
