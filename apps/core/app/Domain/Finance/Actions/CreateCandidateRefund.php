<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\CandidateRefund;
use App\Domain\Finance\Services\CurrencyConverter;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Processing\Models\ProcessingTask;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreateCandidateRefund
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CurrencyConverter $converter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     candidate_receivable_id: string,
     *     processing_task_id?: string|null,
     *     refund_date: string,
     *     amount: string,
     *     reason_type: string,
     *     reason: string,
     *     payout_account_id: string
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): CandidateRefund
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('CreateCandidateRefund requires an active tenant context.');
        }

        $receivable = CandidateReceivable::query()
            ->where('tenant_id', $tenantId)
            ->find($data['candidate_receivable_id']);

        if ($receivable === null) {
            throw ValidationException::withMessages([
                'candidate_receivable_id' => ['Candidate receivable was not found for this agency.'],
            ]);
        }

        $amount = $this->converter->normalizeMoney($data['amount'], 'amount');
        if (bccomp($amount, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Refund amount must be greater than zero.'],
            ]);
        }

        /** @var numeric-string $paid */
        $paid = is_numeric($receivable->paid_amount) ? $receivable->paid_amount : '0';
        /** @var numeric-string $refunded */
        $refunded = is_numeric($receivable->refunded_amount) ? $receivable->refunded_amount : '0';
        $reservedRaw = CandidateRefund::query()
            ->where('tenant_id', $tenantId)
            ->where('candidate_receivable_id', $receivable->id)
            ->whereIn('status', [CandidateRefund::STATUS_PENDING, CandidateRefund::STATUS_APPROVED])
            ->sum('amount');
        /** @var numeric-string $reserved */
        $reserved = (string) $reservedRaw;

        $refundable = bcsub(bcsub($paid, $refunded, 4), $reserved, 4);

        if (bccomp($amount, $refundable, 4) > 0) {
            throw ValidationException::withMessages([
                'amount' => ["Refund amount {$amount} exceeds refundable balance {$refundable} {$receivable->currency}."],
            ]);
        }

        $processingTaskId = isset($data['processing_task_id']) && $data['processing_task_id'] !== '' ? $data['processing_task_id'] : null;
        if ($processingTaskId !== null) {
            $taskExists = ProcessingTask::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $processingTaskId)
                ->exists();

            if (! $taskExists) {
                throw ValidationException::withMessages([
                    'processing_task_id' => ['Referenced processing task was not found for this agency.'],
                ]);
            }
        }

        /** @var Account|null $payoutAccount */
        $payoutAccount = Account::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $data['payout_account_id'])
            ->where('is_active', true)
            ->first();

        if ($payoutAccount === null || $payoutAccount->type !== AccountCatalog::TYPE_ASSET) {
            throw ValidationException::withMessages([
                'payout_account_id' => ['Payout account must be an active asset (cash/bank) account.'],
            ]);
        }

        $refundNo = sprintf('RFD-%s-%s', str_replace('-', '', $data['refund_date']), strtoupper(Str::random(5)));

        /** @var CandidateRefund $refund */
        $refund = CandidateRefund::query()->create([
            'tenant_id' => $tenantId,
            'refund_no' => $refundNo,
            'candidate_receivable_id' => $receivable->id,
            'processing_task_id' => $processingTaskId,
            'refund_date' => $data['refund_date'],
            'amount' => $amount,
            'currency' => $receivable->currency,
            'reason_type' => $data['reason_type'],
            'reason' => trim($data['reason']),
            'payout_account_id' => $payoutAccount->id,
            'status' => CandidateRefund::STATUS_PENDING,
            'created_by' => $actor?->id,
        ]);

        $this->auditLogger->record(
            'candidate_refund_requested',
            $refund,
            null,
            [
                'refund_no' => $refundNo,
                'receivable_id' => $receivable->id,
                'amount' => $amount,
                'currency' => $receivable->currency,
                'reason_type' => $refund->reason_type,
            ],
            $actor
        );

        return $refund->load(['receivable.candidate', 'payoutAccount', 'processingTask']);
    }
}
