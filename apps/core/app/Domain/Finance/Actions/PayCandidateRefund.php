<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\CandidateRefund;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PayCandidateRefund
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(CandidateRefund $refund, ?string $payoutDate, User $actor): CandidateRefund
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $refund->tenant_id !== $tenantId) {
            throw new RuntimeException('Cannot pay a refund outside the owning tenant context.');
        }

        if ($refund->status !== CandidateRefund::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'refund' => ["Only approved refunds can be paid (current status: {$refund->status})."],
            ]);
        }

        $refund->loadMissing(['receivable', 'payoutAccount']);
        /** @var CandidateReceivable $receivable */
        $receivable = $refund->receivable;
        /** @var Account $payoutAccount */
        $payoutAccount = $refund->payoutAccount;

        $debitCode = $receivable->revenue_recognized_at !== null
            ? AccountCatalog::CODE_SERVICE_REVENUE
            : AccountCatalog::CODE_DEFERRED_REVENUE;

        /** @var Account|null $debitAccount */
        $debitAccount = Account::query()->where('tenant_id', $tenantId)->where('code', $debitCode)->first();
        if ($debitAccount === null) {
            throw ValidationException::withMessages([
                'accounts' => ["Required ledger account {$debitCode} is missing."],
            ]);
        }

        $date = $payoutDate !== null && trim($payoutDate) !== '' ? trim($payoutDate) : $refund->refund_date->toDateString();

        return DB::transaction(function () use ($refund, $receivable, $debitAccount, $payoutAccount, $date, $actor): CandidateRefund {
            /** @var numeric-string $refundAmt */
            $refundAmt = is_numeric($refund->amount) ? $refund->amount : '0';
            /** @var numeric-string $paidAmt */
            $paidAmt = is_numeric($receivable->paid_amount) ? $receivable->paid_amount : '0';
            /** @var numeric-string $alreadyRefunded */
            $alreadyRefunded = is_numeric($receivable->refunded_amount) ? $receivable->refunded_amount : '0';

            $entry = $this->ledgerService->post([
                'entry_date' => $date,
                'description' => "Candidate refund {$refund->refund_no} ({$refund->reason_type})",
                'reference_type' => 'candidate_refund',
                'reference_id' => $refund->id,
                'lines' => [
                    [
                        'account_id' => $debitAccount->id,
                        'currency' => $refund->currency,
                        'debit' => bcadd($refundAmt, '0', 4),
                        'credit' => '0.0000',
                        'memo' => $refund->refund_no,
                    ],
                    [
                        'account_id' => $payoutAccount->id,
                        'currency' => $refund->currency,
                        'debit' => '0.0000',
                        'credit' => bcadd($refundAmt, '0', 4),
                        'memo' => $refund->refund_no,
                    ],
                ],
            ], $actor);

            $refund->update([
                'status' => CandidateRefund::STATUS_PAID,
                'refund_date' => $date,
                'journal_entry_id' => $entry->id,
                'paid_at' => now(),
            ]);

            $newRefunded = bcadd($alreadyRefunded, $refundAmt, 4);
            $newStatus = bccomp($newRefunded, $paidAmt, 4) >= 0
                ? CandidateReceivable::STATUS_REFUNDED
                : $receivable->status;

            $receivable->update([
                'refunded_amount' => $newRefunded,
                'status' => $newStatus,
            ]);

            $this->auditLogger->record(
                'candidate_refund_paid',
                $refund,
                ['status' => CandidateRefund::STATUS_APPROVED],
                [
                    'status' => CandidateRefund::STATUS_PAID,
                    'refund_no' => $refund->refund_no,
                    'amount' => bcadd($refundAmt, '0', 4),
                    'currency' => $refund->currency,
                    'journal_entry_id' => $entry->id,
                ],
                $actor
            );

            return $refund->load(['receivable.candidate', 'payoutAccount', 'approver']);
        });
    }
}
