<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class RecognizeReceivableRevenue
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Reclassifies net collected fee (paid - refunded) from Deferred Revenue (2100) to Service Revenue (4000).
     *
     * @throws ValidationException
     */
    public function execute(CandidateReceivable $receivable, string $recognitionDate, ?User $actor = null): CandidateReceivable
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $receivable->tenant_id !== $tenantId) {
            throw new RuntimeException('Cannot recognize revenue outside the owning tenant context.');
        }

        if ($receivable->revenue_recognized_at !== null) {
            throw ValidationException::withMessages([
                'receivable' => ['Revenue has already been recognized for this receivable.'],
            ]);
        }

        if (in_array($receivable->status, [CandidateReceivable::STATUS_CANCELLED, CandidateReceivable::STATUS_REFUNDED], true)) {
            throw ValidationException::withMessages([
                'receivable' => ["Cannot recognize revenue on a {$receivable->status} receivable."],
            ]);
        }

        /** @var numeric-string $paid */
        $paid = is_numeric($receivable->paid_amount) ? $receivable->paid_amount : '0';
        /** @var numeric-string $refunded */
        $refunded = is_numeric($receivable->refunded_amount) ? $receivable->refunded_amount : '0';
        $recognizable = bcsub($paid, $refunded, 4);

        if (bccomp($recognizable, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'receivable' => ['No net collected balance available to recognize as revenue.'],
            ]);
        }

        /** @var Account|null $deferred */
        $deferred = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_DEFERRED_REVENUE)->first();
        /** @var Account|null $revenue */
        $revenue = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_SERVICE_REVENUE)->first();

        if ($deferred === null || $revenue === null) {
            throw ValidationException::withMessages([
                'accounts' => ['Default accounts 2100 (Deferred Agency Revenue) and 4000 (Recruitment Service Revenue) are required.'],
            ]);
        }

        return DB::transaction(function () use (
            $receivable,
            $recognitionDate,
            $recognizable,
            $deferred,
            $revenue,
            $actor,
        ): CandidateReceivable {
            $entry = $this->ledgerService->post([
                'entry_date' => $recognitionDate,
                'description' => "Revenue recognition for {$receivable->receivable_code}",
                'reference_type' => 'candidate_receivable_recognition',
                'reference_id' => $receivable->id,
                'lines' => [
                    [
                        'account_id' => $deferred->id,
                        'currency' => $receivable->currency,
                        'debit' => $recognizable,
                        'credit' => '0.0000',
                        'memo' => $receivable->receivable_code,
                    ],
                    [
                        'account_id' => $revenue->id,
                        'currency' => $receivable->currency,
                        'debit' => '0.0000',
                        'credit' => $recognizable,
                        'memo' => $receivable->receivable_code,
                    ],
                ],
            ], $actor);

            $receivable->update([
                'revenue_recognized_at' => now(),
                'recognition_journal_entry_id' => $entry->id,
            ]);

            $this->auditLogger->record(
                'receivable_revenue_recognized',
                $receivable,
                null,
                [
                    'receivable_code' => $receivable->receivable_code,
                    'recognized_amount' => $recognizable,
                    'currency' => $receivable->currency,
                    'journal_entry_id' => $entry->id,
                ],
                $actor
            );

            return $receivable->load(['candidate', 'application', 'scheduleItems', 'receipts', 'refunds']);
        });
    }
}
