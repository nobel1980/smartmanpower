<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Services\LedgerService;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ReverseCommission
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(Commission $commission, string $entryDate, string $reason, User $actor): Commission
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $commission->tenant_id !== $tenantId) {
            throw new RuntimeException('Cannot reverse a commission outside the owning tenant context.');
        }

        if ($commission->status === Commission::STATUS_REVERSED) {
            throw ValidationException::withMessages([
                'commission' => ['This commission has already been reversed.'],
            ]);
        }

        /** @var numeric-string $paid */
        $paid = is_numeric($commission->paid_amount) ? $commission->paid_amount : '0';
        if (bccomp($paid, '0.0000', 4) > 0) {
            throw ValidationException::withMessages([
                'commission' => ['Paid or partially paid commissions cannot be reversed.'],
            ]);
        }

        $commission->loadMissing('accrualJournalEntry');
        /** @var JournalEntry $accrualEntry */
        $accrualEntry = $commission->accrualJournalEntry;

        return DB::transaction(function () use ($commission, $accrualEntry, $entryDate, $reason, $actor): Commission {
            $reversal = $this->ledgerService->reverse($accrualEntry, $entryDate, $reason, $actor);

            $commission->update([
                'status' => Commission::STATUS_REVERSED,
                'reversal_journal_entry_id' => $reversal->id,
            ]);

            $this->auditLogger->record(
                'commission_reversed',
                $commission,
                ['status' => Commission::STATUS_ACCRUED],
                [
                    'status' => Commission::STATUS_REVERSED,
                    'commission_code' => $commission->commission_code,
                    'reversal_journal_entry_id' => $reversal->id,
                    'reason' => trim($reason),
                ],
                $actor
            );

            return $commission->load(['subAgent', 'candidate', 'rule', 'application']);
        });
    }
}
