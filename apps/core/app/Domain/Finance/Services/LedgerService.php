<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Models\JournalLine;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The single authoritative entry point for writing double-entry journal records.
 *
 * Guarantees:
 *   - All amounts are handled strictly as decimal strings via bcmath (scale 4, zero floats).
 *   - Debits equal credits strictly per currency.
 *   - Lines are strictly single-sided positive debit OR positive credit.
 *   - Accounts must belong to the active tenant, be active, and match any account currency lock.
 *   - Posting date must not fall inside a locked fiscal period.
 *   - Idempotency keys deduplicate repeat postings cleanly per tenant.
 *   - Reversals append offsetting entries without ever mutating the original entry.
 */
final class LedgerService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     entry_date: string,
     *     description: string,
     *     entry_no?: string|null,
     *     reference_type?: string|null,
     *     reference_id?: string|null,
     *     reverses_entry_id?: string|null,
     *     idempotency_key?: string|null,
     *     lines: list<array{
     *         account_id: string,
     *         currency: string,
     *         debit?: string|int|null,
     *         credit?: string|int|null,
     *         memo?: string|null
     *     }>
     * }  $payload
     *
     * @throws ValidationException
     */
    public function post(array $payload, ?User $actor = null): JournalEntry
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('LedgerService::post() requires an active tenant context.');
        }

        $idempotencyKey = isset($payload['idempotency_key']) && trim($payload['idempotency_key']) !== ''
            ? trim($payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = JournalEntry::query()
                ->where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing->load(['lines.account', 'reversesEntry', 'reversedByEntry', 'postedBy']);
            }
        }

        $entryDate = $this->normalizeDate($payload['entry_date']);
        $description = trim($payload['description']);

        if ($description === '') {
            throw ValidationException::withMessages([
                'description' => ['A journal entry description is required.'],
            ]);
        }

        $rawLines = $payload['lines'];

        if (count($rawLines) < 2) {
            throw ValidationException::withMessages([
                'lines' => ['A journal entry must contain at least 2 lines.'],
            ]);
        }

        $normalizedLines = [];
        $debitsByCurrency = [];
        $creditsByCurrency = [];
        $accountIds = [];

        foreach ($rawLines as $index => $line) {
            $currency = strtoupper(trim($line['currency']));

            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw ValidationException::withMessages([
                    "lines.{$index}.currency" => ['Currency must be a 3-letter ISO code (e.g. BDT, SAR, USD).'],
                ]);
            }

            $debit = $this->parseAmount($line['debit'] ?? '0', "lines.{$index}.debit");
            $credit = $this->parseAmount($line['credit'] ?? '0', "lines.{$index}.credit");

            $debitPos = bccomp($debit, '0.0000', 4) > 0;
            $creditPos = bccomp($credit, '0.0000', 4) > 0;

            if ($debitPos === $creditPos) {
                throw ValidationException::withMessages([
                    "lines.{$index}" => ['Each journal line must have either a positive debit or a positive credit, not both or zero.'],
                ]);
            }

            $accountId = trim($line['account_id']);
            if (! Str::isUuid($accountId)) {
                throw ValidationException::withMessages([
                    "lines.{$index}.account_id" => ['Account ID must be a valid UUID.'],
                ]);
            }

            $accountIds[$accountId] = true;
            $debitsByCurrency[$currency] = bcadd($debitsByCurrency[$currency] ?? '0.0000', $debit, 4);
            $creditsByCurrency[$currency] = bcadd($creditsByCurrency[$currency] ?? '0.0000', $credit, 4);

            $memo = isset($line['memo']) && trim($line['memo']) !== '' ? trim($line['memo']) : null;

            $normalizedLines[] = [
                'account_id' => $accountId,
                'currency' => $currency,
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $memo,
                'line_no' => $index + 1,
            ];
        }

        // Strict per-currency double-entry balance check.
        ksort($debitsByCurrency);
        foreach ($debitsByCurrency as $currency => $totalDebits) {
            $totalCredits = $creditsByCurrency[$currency] ?? '0.0000';

            if (bccomp($totalDebits, $totalCredits, 4) !== 0) {
                throw ValidationException::withMessages([
                    'lines' => [
                        sprintf(
                            'Journal entry is out of balance for currency %s (debits %s, credits %s).',
                            $currency,
                            $totalDebits,
                            $totalCredits
                        ),
                    ],
                ]);
            }
        }

        $accounts = Account::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', array_keys($accountIds))
            ->get()
            ->keyBy('id');

        foreach ($normalizedLines as $index => $line) {
            /** @var Account|null $account */
            $account = $accounts->get($line['account_id']);

            if ($account === null) {
                throw ValidationException::withMessages([
                    "lines.{$index}.account_id" => ['Referenced account was not found for this agency.'],
                ]);
            }

            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    "lines.{$index}.account_id" => ["Account {$account->code} ({$account->name}) is inactive and cannot accept postings."],
                ]);
            }

            if ($account->currency !== null && $account->currency !== $line['currency']) {
                throw ValidationException::withMessages([
                    "lines.{$index}.currency" => ["Account {$account->code} only accepts postings in {$account->currency}."],
                ]);
            }
        }

        $referenceType = isset($payload['reference_type']) && trim($payload['reference_type']) !== ''
            ? trim($payload['reference_type'])
            : null;
        $referenceId = isset($payload['reference_id']) && trim($payload['reference_id']) !== ''
            ? trim($payload['reference_id'])
            : null;
        $reversesEntryId = isset($payload['reverses_entry_id']) && trim($payload['reverses_entry_id']) !== ''
            ? trim($payload['reverses_entry_id'])
            : null;
        $requestedEntryNo = isset($payload['entry_no']) && trim($payload['entry_no']) !== ''
            ? trim($payload['entry_no'])
            : null;

        /** @var JournalEntry $entry */
        $entry = DB::transaction(function () use (
            $tenantId,
            $idempotencyKey,
            $entryDate,
            $description,
            $requestedEntryNo,
            $referenceType,
            $referenceId,
            $reversesEntryId,
            $normalizedLines,
            $debitsByCurrency,
            $actor,
        ): JournalEntry {
            if ($idempotencyKey !== null) {
                $existing = JournalEntry::query()
                    ->where('tenant_id', $tenantId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $this->assertDateNotLocked($tenantId, $entryDate);

            $entryNo = $requestedEntryNo ?? $this->generateEntryNo($tenantId, $entryDate);
            $now = now();

            /** @var JournalEntry $created */
            $created = JournalEntry::query()->create([
                'tenant_id' => $tenantId,
                'entry_no' => $entryNo,
                'entry_date' => $entryDate,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reverses_entry_id' => $reversesEntryId,
                'idempotency_key' => $idempotencyKey,
                'posted_by' => $actor?->id,
                'posted_at' => $now,
                'created_at' => $now,
            ]);

            foreach ($normalizedLines as $line) {
                JournalLine::query()->create([
                    'tenant_id' => $tenantId,
                    'journal_entry_id' => $created->id,
                    'account_id' => $line['account_id'],
                    'currency' => $line['currency'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'],
                    'line_no' => $line['line_no'],
                    'created_at' => $now,
                ]);
            }

            $this->auditLogger->record(
                'journal_posted',
                $created,
                null,
                [
                    'entry_no' => $created->entry_no,
                    'entry_date' => $entryDate,
                    'currencies' => array_keys($debitsByCurrency),
                    'totals' => $debitsByCurrency,
                    'reverses_entry_id' => $reversesEntryId,
                    'line_count' => count($normalizedLines),
                ],
                $actor
            );

            return $created;
        });

        return $entry->load(['lines.account', 'reversesEntry', 'reversedByEntry', 'postedBy']);
    }

    /**
     * Post an offsetting reversal entry without mutating the original entry.
     *
     * @throws ValidationException
     */
    public function reverse(JournalEntry $entry, string $entryDate, string $reason, ?User $actor = null): JournalEntry
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $entry->tenant_id !== $tenantId) {
            throw new RuntimeException('Cannot reverse a journal entry outside its owning tenant context.');
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'reason' => ['A reversal reason is required.'],
            ]);
        }

        if ($entry->reverses_entry_id !== null) {
            throw ValidationException::withMessages([
                'journal_entry' => ['Cannot reverse an entry that is already a reversal.'],
            ]);
        }

        $alreadyReversed = JournalEntry::query()
            ->where('tenant_id', $tenantId)
            ->where('reverses_entry_id', $entry->id)
            ->exists();

        if ($alreadyReversed) {
            throw ValidationException::withMessages([
                'journal_entry' => ["Journal entry {$entry->entry_no} has already been reversed."],
            ]);
        }

        $entry->loadMissing('lines');

        $flippedLines = [];
        foreach ($entry->lines as $line) {
            $flippedLines[] = [
                'account_id' => $line->account_id,
                'currency' => $line->currency,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'memo' => $line->memo !== null ? "Reversal: {$line->memo}" : "Reversal of {$entry->entry_no}",
            ];
        }

        $reversal = $this->post([
            'entry_date' => $entryDate,
            'description' => Str::limit("Reversal of {$entry->entry_no}: {$trimmedReason}", 500, ''),
            'reference_type' => $entry->reference_type,
            'reference_id' => $entry->reference_id,
            'reverses_entry_id' => $entry->id,
            'lines' => $flippedLines,
        ], $actor);

        $this->auditLogger->record(
            'journal_reversed',
            $reversal,
            [
                'original_entry_id' => $entry->id,
                'original_entry_no' => $entry->entry_no,
            ],
            [
                'reversal_entry_id' => $reversal->id,
                'reversal_entry_no' => $reversal->entry_no,
                'reason' => $trimmedReason,
            ],
            $actor
        );

        return $reversal;
    }

    /**
     * @throws ValidationException
     */
    private function assertDateNotLocked(string $tenantId, string $entryDate): void
    {
        /** @var FiscalPeriod|null $lockedPeriod */
        $lockedPeriod = FiscalPeriod::query()
            ->where('tenant_id', $tenantId)
            ->where('status', FiscalPeriod::STATUS_LOCKED)
            ->whereDate('start_date', '<=', $entryDate)
            ->whereDate('end_date', '>=', $entryDate)
            ->first();

        if ($lockedPeriod !== null) {
            throw ValidationException::withMessages([
                'entry_date' => [
                    "Posting date {$entryDate} falls inside locked fiscal period {$lockedPeriod->name}.",
                ],
            ]);
        }
    }

    private function generateEntryNo(string $tenantId, string $entryDate): string
    {
        $dateSegment = str_replace('-', '', $entryDate);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = sprintf('JE-%s-%s', $dateSegment, strtoupper(Str::random(6)));
            $exists = JournalEntry::query()
                ->where('tenant_id', $tenantId)
                ->where('entry_no', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }
        }

        return sprintf('JE-%s-%s', $dateSegment, strtoupper(substr(str_replace('-', '', (string) Str::uuid()), 0, 10)));
    }

    /**
     * @throws ValidationException
     */
    private function normalizeDate(string $value): string
    {
        $trimmed = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            throw ValidationException::withMessages([
                'entry_date' => ['Entry date must be formatted as YYYY-MM-DD.'],
            ]);
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed);
        } catch (\Throwable) {
            $parsed = null;
        }

        if (! $parsed instanceof Carbon || $parsed->toDateString() !== $trimmed) {
            throw ValidationException::withMessages([
                'entry_date' => ['Entry date is not a valid calendar date.'],
            ]);
        }

        return $trimmed;
    }

    /**
     * Parse an exact non-negative decimal string with up to 4 fraction digits (zero float coercion).
     *
     * @return numeric-string
     *
     * @throws ValidationException
     */
    private function parseAmount(mixed $raw, string $field): string
    {
        if ($raw === null || $raw === '') {
            return '0.0000';
        }

        if (is_int($raw)) {
            $str = (string) $raw;
        } elseif (is_string($raw)) {
            $str = trim($raw);
        } else {
            throw ValidationException::withMessages([
                $field => ['Amount must be passed as a decimal string with up to 4 decimal places.'],
            ]);
        }

        if ($str === '') {
            return '0.0000';
        }

        if (preg_match('/^\d+(\.\d{1,4})?$/', $str) !== 1) {
            throw ValidationException::withMessages([
                $field => ['Amount must be a non-negative decimal with up to 4 decimal places.'],
            ]);
        }

        /** @var numeric-string $str */
        return bcadd($str, '0', 4);
    }
}
