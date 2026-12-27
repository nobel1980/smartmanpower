<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceipt;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\PaymentScheduleItem;
use App\Domain\Finance\Services\CurrencyConverter;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class RecordCandidateReceipt
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly CurrencyConverter $converter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     receipt_no?: string|null,
     *     payment_schedule_item_id?: string|null,
     *     receipt_date: string,
     *     paid_amount: string,
     *     paid_currency?: string|null,
     *     exchange_rate_id?: string|null,
     *     payment_method: string,
     *     deposit_account_id: string,
     *     reference_no?: string|null,
     *     notes?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(CandidateReceivable $receivable, array $data, ?User $actor = null): CandidateReceipt
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null || $receivable->tenant_id !== $tenantId) {
            throw new RuntimeException('Cannot record a receipt outside the owning tenant context.');
        }

        if (in_array($receivable->status, [CandidateReceivable::STATUS_CANCELLED, CandidateReceivable::STATUS_REFUNDED], true)) {
            throw ValidationException::withMessages([
                'receivable' => ["Cannot record receipts against a {$receivable->status} receivable."],
            ]);
        }

        /** @var numeric-string $totalAmt */
        $totalAmt = is_numeric($receivable->total_amount) ? $receivable->total_amount : '0';
        /** @var numeric-string $alreadyPaid */
        $alreadyPaid = is_numeric($receivable->paid_amount) ? $receivable->paid_amount : '0';
        $remainingDue = bcsub($totalAmt, $alreadyPaid, 4);

        if (bccomp($remainingDue, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'receivable' => ['This receivable is already fully paid.'],
            ]);
        }

        $paidAmount = $this->converter->normalizeMoney($data['paid_amount'], 'paid_amount');
        if (bccomp($paidAmount, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'paid_amount' => ['Receipt amount must be greater than zero.'],
            ]);
        }

        $paidCurrency = isset($data['paid_currency']) && trim($data['paid_currency']) !== ''
            ? strtoupper(trim($data['paid_currency']))
            : $receivable->currency;

        $exchangeRateId = null;
        $appliedRate = null;

        if ($paidCurrency === $receivable->currency) {
            $appliedAmount = $paidAmount;
        } else {
            $resolved = $this->converter->resolveRate(
                $tenantId,
                $paidCurrency,
                $receivable->currency,
                $data['receipt_date'],
                $data['exchange_rate_id'] ?? null,
            );
            $exchangeRateId = $resolved['exchange_rate_id'];
            $appliedRate = $resolved['rate'];
            $appliedAmount = $this->converter->convert($paidAmount, $appliedRate);
        }

        if (bccomp($appliedAmount, $remainingDue, 4) > 0) {
            throw ValidationException::withMessages([
                'paid_amount' => ["Applied amount {$appliedAmount} {$receivable->currency} exceeds remaining due {$remainingDue} {$receivable->currency}."],
            ]);
        }

        /** @var Account|null $depositAccount */
        $depositAccount = Account::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $data['deposit_account_id'])
            ->where('is_active', true)
            ->first();

        if ($depositAccount === null || $depositAccount->type !== AccountCatalog::TYPE_ASSET) {
            throw ValidationException::withMessages([
                'deposit_account_id' => ['Deposit account must be an active asset (cash/bank) account.'],
            ]);
        }

        /** @var Account|null $arAccount */
        $arAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_CANDIDATE_RECEIVABLES)->first();
        if ($arAccount === null) {
            throw ValidationException::withMessages([
                'accounts' => ['Default account 1200 (Candidate Receivables) is missing.'],
            ]);
        }

        $fxAccount = null;
        if ($paidCurrency !== $receivable->currency) {
            $fxAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_FX_CLEARING)->first();
            if ($fxAccount === null) {
                throw ValidationException::withMessages([
                    'accounts' => ['Default account 3900 (FX Currency Clearing) is required for cross-currency receipts.'],
                ]);
            }
        }

        $targetItem = null;
        if (isset($data['payment_schedule_item_id']) && $data['payment_schedule_item_id'] !== '') {
            $targetItem = PaymentScheduleItem::query()
                ->where('tenant_id', $tenantId)
                ->where('candidate_receivable_id', $receivable->id)
                ->find($data['payment_schedule_item_id']);

            if ($targetItem === null) {
                throw ValidationException::withMessages([
                    'payment_schedule_item_id' => ['Selected schedule installment does not belong to this receivable.'],
                ]);
            }
        }

        return DB::transaction(function () use (
            $tenantId,
            $receivable,
            $data,
            $paidAmount,
            $paidCurrency,
            $appliedAmount,
            $exchangeRateId,
            $appliedRate,
            $depositAccount,
            $arAccount,
            $fxAccount,
            $targetItem,
            $alreadyPaid,
            $totalAmt,
            $actor,
        ): CandidateReceipt {
            $receiptNo = isset($data['receipt_no']) && trim($data['receipt_no']) !== ''
                ? strtoupper(trim($data['receipt_no']))
                : sprintf('RCT-%s-%s', str_replace('-', '', $data['receipt_date']), strtoupper(Str::random(5)));

            if ($paidCurrency === $receivable->currency) {
                $lines = [
                    [
                        'account_id' => $depositAccount->id,
                        'currency' => $paidCurrency,
                        'debit' => $paidAmount,
                        'credit' => '0.0000',
                        'memo' => $receiptNo,
                    ],
                    [
                        'account_id' => $arAccount->id,
                        'currency' => $receivable->currency,
                        'debit' => '0.0000',
                        'credit' => $appliedAmount,
                        'memo' => $receivable->receivable_code,
                    ],
                ];
            } else {
                /** @var Account $fxAccount */
                $lines = [
                    [
                        'account_id' => $depositAccount->id,
                        'currency' => $paidCurrency,
                        'debit' => $paidAmount,
                        'credit' => '0.0000',
                        'memo' => $receiptNo,
                    ],
                    [
                        'account_id' => $fxAccount->id,
                        'currency' => $paidCurrency,
                        'debit' => '0.0000',
                        'credit' => $paidAmount,
                        'memo' => "FX clearing ({$receiptNo})",
                    ],
                    [
                        'account_id' => $fxAccount->id,
                        'currency' => $receivable->currency,
                        'debit' => $appliedAmount,
                        'credit' => '0.0000',
                        'memo' => "FX clearing ({$receiptNo})",
                    ],
                    [
                        'account_id' => $arAccount->id,
                        'currency' => $receivable->currency,
                        'debit' => '0.0000',
                        'credit' => $appliedAmount,
                        'memo' => $receivable->receivable_code,
                    ],
                ];
            }

            $entry = $this->ledgerService->post([
                'entry_date' => $data['receipt_date'],
                'description' => "Candidate receipt {$receiptNo} for {$receivable->receivable_code}",
                'reference_type' => 'candidate_receipt',
                'reference_id' => $receivable->id,
                'lines' => $lines,
            ], $actor);

            // Allocate payment across schedule items (targeted item first, then oldest unpaid)
            $unallocated = $appliedAmount;
            $items = PaymentScheduleItem::query()
                ->where('tenant_id', $tenantId)
                ->where('candidate_receivable_id', $receivable->id)
                ->whereIn('status', [PaymentScheduleItem::STATUS_PENDING, PaymentScheduleItem::STATUS_PARTIAL])
                ->orderBy('due_date')
                ->orderBy('installment_no')
                ->get();

            if ($targetItem !== null) {
                $items = $items->sortBy(fn (PaymentScheduleItem $item): int => $item->id === $targetItem->id ? 0 : 1)->values();
            }

            foreach ($items as $item) {
                if (bccomp($unallocated, '0.0000', 4) <= 0) {
                    break;
                }

                /** @var numeric-string $itemAmt */
                $itemAmt = is_numeric($item->amount) ? $item->amount : '0';
                /** @var numeric-string $itemPaid */
                $itemPaid = is_numeric($item->paid_amount) ? $item->paid_amount : '0';
                $itemRemaining = bcsub($itemAmt, $itemPaid, 4);

                if (bccomp($itemRemaining, '0.0000', 4) <= 0) {
                    continue;
                }

                $apply = bccomp($unallocated, $itemRemaining, 4) >= 0 ? $itemRemaining : $unallocated;
                $newItemPaid = bcadd($itemPaid, $apply, 4);

                $item->update([
                    'paid_amount' => $newItemPaid,
                    'status' => bccomp($newItemPaid, $itemAmt, 4) >= 0
                        ? PaymentScheduleItem::STATUS_PAID
                        : PaymentScheduleItem::STATUS_PARTIAL,
                ]);

                $unallocated = bcsub($unallocated, $apply, 4);
            }

            $newPaid = bcadd($alreadyPaid, $appliedAmount, 4);
            $newStatus = bccomp($newPaid, $totalAmt, 4) >= 0
                ? CandidateReceivable::STATUS_PAID
                : CandidateReceivable::STATUS_PARTIAL;

            $receivable->update([
                'paid_amount' => $newPaid,
                'status' => $newStatus,
            ]);

            /** @var CandidateReceipt $receipt */
            $receipt = CandidateReceipt::query()->create([
                'tenant_id' => $tenantId,
                'receipt_no' => $receiptNo,
                'candidate_receivable_id' => $receivable->id,
                'payment_schedule_item_id' => $targetItem?->id,
                'receipt_date' => $data['receipt_date'],
                'amount' => $appliedAmount,
                'currency' => $receivable->currency,
                'paid_amount' => $paidAmount,
                'paid_currency' => $paidCurrency,
                'exchange_rate_id' => $exchangeRateId,
                'applied_rate' => $appliedRate,
                'payment_method' => $data['payment_method'],
                'deposit_account_id' => $depositAccount->id,
                'reference_no' => isset($data['reference_no']) && trim($data['reference_no']) !== '' ? trim($data['reference_no']) : null,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'journal_entry_id' => $entry->id,
                'received_by' => $actor?->id,
            ]);

            $this->auditLogger->record(
                'candidate_receipt_recorded',
                $receipt,
                null,
                [
                    'receipt_no' => $receiptNo,
                    'receivable_id' => $receivable->id,
                    'applied_amount' => $appliedAmount,
                    'currency' => $receivable->currency,
                    'paid_amount' => $paidAmount,
                    'paid_currency' => $paidCurrency,
                    'journal_entry_id' => $entry->id,
                ],
                $actor
            );

            return $receipt->load(['depositAccount', 'scheduleItem', 'receiver']);
        });
    }
}
