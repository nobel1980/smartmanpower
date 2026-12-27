<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\PaymentScheduleItem;
use App\Domain\Finance\Services\CurrencyConverter;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreateCandidateReceivable
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly CurrencyConverter $converter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     receivable_code?: string|null,
     *     candidate_id: string,
     *     application_id?: string|null,
     *     issue_date: string,
     *     currency: string,
     *     total_amount: string,
     *     notes?: string|null,
     *     installments: list<array{
     *         label: string,
     *         due_date: string,
     *         amount: string,
     *         stage_code?: string|null
     *     }>
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): CandidateReceivable
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('CreateCandidateReceivable requires an active tenant context.');
        }

        $candidate = Candidate::query()->where('tenant_id', $tenantId)->find($data['candidate_id']);
        if ($candidate === null) {
            throw ValidationException::withMessages([
                'candidate_id' => ['Candidate was not found for this agency.'],
            ]);
        }

        $applicationId = isset($data['application_id']) && $data['application_id'] !== '' ? $data['application_id'] : null;
        if ($applicationId !== null) {
            $app = Application::query()
                ->where('tenant_id', $tenantId)
                ->where('candidate_id', $candidate->id)
                ->find($applicationId);

            if ($app === null) {
                throw ValidationException::withMessages([
                    'application_id' => ['Application does not belong to the selected candidate.'],
                ]);
            }
        }

        $currency = strtoupper(trim($data['currency']));
        $totalAmount = $this->converter->normalizeMoney($data['total_amount'], 'total_amount');

        if (bccomp($totalAmount, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'total_amount' => ['Total amount must be greater than zero.'],
            ]);
        }

        $installments = $data['installments'];
        if ($installments === []) {
            throw ValidationException::withMessages([
                'installments' => ['At least one payment schedule installment is required.'],
            ]);
        }

        $sum = '0.0000';
        $normalizedInstallments = [];
        foreach ($installments as $idx => $item) {
            $amount = $this->converter->normalizeMoney($item['amount'], "installments.{$idx}.amount");
            if (bccomp($amount, '0.0000', 4) <= 0) {
                throw ValidationException::withMessages([
                    "installments.{$idx}.amount" => ['Installment amount must be greater than zero.'],
                ]);
            }
            $sum = bcadd($sum, $amount, 4);
            $normalizedInstallments[] = [
                'installment_no' => $idx + 1,
                'label' => trim($item['label']),
                'stage_code' => isset($item['stage_code']) && trim($item['stage_code']) !== '' ? trim($item['stage_code']) : null,
                'due_date' => $item['due_date'],
                'amount' => $amount,
            ];
        }

        if (bccomp($sum, $totalAmount, 4) !== 0) {
            throw ValidationException::withMessages([
                'installments' => ["Installment amounts sum to {$sum}, which does not equal total amount {$totalAmount}."],
            ]);
        }

        /** @var Account|null $arAccount */
        $arAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_CANDIDATE_RECEIVABLES)->first();
        /** @var Account|null $deferredAccount */
        $deferredAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_DEFERRED_REVENUE)->first();

        if ($arAccount === null || $deferredAccount === null) {
            throw ValidationException::withMessages([
                'accounts' => ['Default ledger accounts 1200 (Candidate Receivables) and 2100 (Deferred Agency Revenue) are required.'],
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $data,
            $candidate,
            $applicationId,
            $currency,
            $totalAmount,
            $normalizedInstallments,
            $arAccount,
            $deferredAccount,
            $actor,
        ): CandidateReceivable {
            $code = isset($data['receivable_code']) && trim($data['receivable_code']) !== ''
                ? strtoupper(trim($data['receivable_code']))
                : sprintf('RCV-%s-%s', str_replace('-', '', $data['issue_date']), strtoupper(Str::random(5)));

            $entry = $this->ledgerService->post([
                'entry_date' => $data['issue_date'],
                'description' => "Candidate receivable {$code} ({$candidate->full_name})",
                'reference_type' => 'candidate_receivable',
                'lines' => [
                    [
                        'account_id' => $arAccount->id,
                        'currency' => $currency,
                        'debit' => $totalAmount,
                        'credit' => '0.0000',
                        'memo' => $code,
                    ],
                    [
                        'account_id' => $deferredAccount->id,
                        'currency' => $currency,
                        'debit' => '0.0000',
                        'credit' => $totalAmount,
                        'memo' => $code,
                    ],
                ],
            ], $actor);

            /** @var CandidateReceivable $receivable */
            $receivable = CandidateReceivable::query()->create([
                'tenant_id' => $tenantId,
                'receivable_code' => $code,
                'candidate_id' => $candidate->id,
                'application_id' => $applicationId,
                'total_amount' => $totalAmount,
                'paid_amount' => '0.0000',
                'refunded_amount' => '0.0000',
                'currency' => $currency,
                'status' => CandidateReceivable::STATUS_OPEN,
                'journal_entry_id' => $entry->id,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'created_by' => $actor?->id,
            ]);

            foreach ($normalizedInstallments as $item) {
                PaymentScheduleItem::query()->create([
                    'tenant_id' => $tenantId,
                    'candidate_receivable_id' => $receivable->id,
                    'installment_no' => $item['installment_no'],
                    'label' => $item['label'],
                    'stage_code' => $item['stage_code'],
                    'due_date' => $item['due_date'],
                    'amount' => $item['amount'],
                    'paid_amount' => '0.0000',
                    'status' => PaymentScheduleItem::STATUS_PENDING,
                ]);
            }

            $this->auditLogger->record(
                'candidate_receivable_created',
                $receivable,
                null,
                [
                    'receivable_code' => $code,
                    'candidate_id' => $candidate->id,
                    'total_amount' => $totalAmount,
                    'currency' => $currency,
                    'journal_entry_id' => $entry->id,
                ],
                $actor
            );

            return $receivable->load(['candidate', 'application', 'scheduleItems', 'receipts', 'refunds']);
        });
    }
}
