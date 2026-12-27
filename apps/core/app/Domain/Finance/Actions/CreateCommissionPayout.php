<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\CommissionPayout;
use App\Domain\Finance\Models\CommissionPayoutItem;
use App\Domain\Finance\Services\CurrencyConverter;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreateCommissionPayout
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly CurrencyConverter $converter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     sub_agent_id: string,
     *     payout_date: string,
     *     payout_account_id: string,
     *     payment_method: string,
     *     paid_currency?: string|null,
     *     exchange_rate_id?: string|null,
     *     reference_no?: string|null,
     *     notes?: string|null,
     *     items: list<array{commission_id: string, amount: string}>
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): CommissionPayout
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('CreateCommissionPayout requires an active tenant context.');
        }

        $subAgent = SubAgent::query()->where('tenant_id', $tenantId)->find($data['sub_agent_id']);
        if ($subAgent === null) {
            throw ValidationException::withMessages([
                'sub_agent_id' => ['Sub-agent was not found for this agency.'],
            ]);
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

        /** @var Account|null $payableAccount */
        $payableAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_SUB_AGENT_PAYABLES)->first();
        if ($payableAccount === null) {
            throw ValidationException::withMessages([
                'accounts' => ['Default account 2000 (Sub-Agent Payables) is missing.'],
            ]);
        }

        if ($data['items'] === []) {
            throw ValidationException::withMessages([
                'items' => ['Select at least one accrued commission to pay out.'],
            ]);
        }

        $commIds = array_column($data['items'], 'commission_id');
        if (count($commIds) !== count(array_unique($commIds))) {
            throw ValidationException::withMessages([
                'items' => ['Duplicate commission entries are not allowed in a single payout.'],
            ]);
        }

        $commissions = Commission::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $commIds)
            ->get()
            ->keyBy('id');

        $commissionCurrency = null;
        $totalAmount = '0.0000';
        $allocations = [];

        foreach ($data['items'] as $idx => $item) {
            /** @var Commission|null $comm */
            $comm = $commissions->get($item['commission_id']);
            if ($comm === null) {
                throw ValidationException::withMessages([
                    "items.{$idx}.commission_id" => ['Commission was not found for this agency.'],
                ]);
            }

            if ($comm->sub_agent_id !== $subAgent->id) {
                throw ValidationException::withMessages([
                    "items.{$idx}.commission_id" => ["Commission {$comm->commission_code} does not belong to the selected sub-agent."],
                ]);
            }

            if (! in_array($comm->status, [Commission::STATUS_ACCRUED, Commission::STATUS_PARTIAL], true)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.commission_id" => ["Commission {$comm->commission_code} is {$comm->status} and cannot be paid."],
                ]);
            }

            if ($commissionCurrency === null) {
                $commissionCurrency = $comm->currency;
            } elseif ($comm->currency !== $commissionCurrency) {
                throw ValidationException::withMessages([
                    'items' => ['All commissions in a single payout batch must share the same currency.'],
                ]);
            }

            $amount = $this->converter->normalizeMoney($item['amount'], "items.{$idx}.amount");
            /** @var numeric-string $commAmt */
            $commAmt = is_numeric($comm->amount) ? $comm->amount : '0';
            /** @var numeric-string $commPaid */
            $commPaid = is_numeric($comm->paid_amount) ? $comm->paid_amount : '0';
            $remaining = bcsub($commAmt, $commPaid, 4);

            if (bccomp($amount, '0.0000', 4) <= 0 || bccomp($amount, $remaining, 4) > 0) {
                throw ValidationException::withMessages([
                    "items.{$idx}.amount" => ["Payout amount {$amount} exceeds remaining payable {$remaining} {$comm->currency} for {$comm->commission_code}."],
                ]);
            }

            $totalAmount = bcadd($totalAmount, $amount, 4);
            $allocations[] = [
                'commission' => $comm,
                'amount' => $amount,
                'new_paid' => bcadd($commPaid, $amount, 4),
                'full_amount' => $commAmt,
            ];
        }

        /** @var string $commissionCurrency */
        $paidCurrency = isset($data['paid_currency']) && trim($data['paid_currency']) !== ''
            ? strtoupper(trim($data['paid_currency']))
            : $commissionCurrency;

        $exchangeRateId = null;
        $appliedRate = null;
        $fxAccount = null;

        if ($paidCurrency === $commissionCurrency) {
            $paidAmount = $totalAmount;
        } else {
            $fxAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_FX_CLEARING)->first();
            if ($fxAccount === null) {
                throw ValidationException::withMessages([
                    'accounts' => ['Default account 3900 (FX Currency Clearing) is required for cross-currency payouts.'],
                ]);
            }

            $resolved = $this->converter->resolveRate(
                $tenantId,
                $commissionCurrency,
                $paidCurrency,
                $data['payout_date'],
                $data['exchange_rate_id'] ?? null,
            );
            $exchangeRateId = $resolved['exchange_rate_id'];
            $appliedRate = $resolved['rate'];
            $paidAmount = $this->converter->convert($totalAmount, $appliedRate);
        }

        return DB::transaction(function () use (
            $tenantId,
            $subAgent,
            $data,
            $totalAmount,
            $commissionCurrency,
            $paidAmount,
            $paidCurrency,
            $exchangeRateId,
            $appliedRate,
            $payableAccount,
            $payoutAccount,
            $fxAccount,
            $allocations,
            $actor,
        ): CommissionPayout {
            $payoutNo = sprintf('PAY-%s-%s', str_replace('-', '', $data['payout_date']), strtoupper(Str::random(5)));

            if ($paidCurrency === $commissionCurrency) {
                $lines = [
                    [
                        'account_id' => $payableAccount->id,
                        'currency' => $commissionCurrency,
                        'debit' => $totalAmount,
                        'credit' => '0.0000',
                        'memo' => $payoutNo,
                    ],
                    [
                        'account_id' => $payoutAccount->id,
                        'currency' => $paidCurrency,
                        'debit' => '0.0000',
                        'credit' => $paidAmount,
                        'memo' => $payoutNo,
                    ],
                ];
            } else {
                /** @var Account $fxAccount */
                $lines = [
                    [
                        'account_id' => $payableAccount->id,
                        'currency' => $commissionCurrency,
                        'debit' => $totalAmount,
                        'credit' => '0.0000',
                        'memo' => $payoutNo,
                    ],
                    [
                        'account_id' => $fxAccount->id,
                        'currency' => $commissionCurrency,
                        'debit' => '0.0000',
                        'credit' => $totalAmount,
                        'memo' => "FX clearing ({$payoutNo})",
                    ],
                    [
                        'account_id' => $fxAccount->id,
                        'currency' => $paidCurrency,
                        'debit' => $paidAmount,
                        'credit' => '0.0000',
                        'memo' => "FX clearing ({$payoutNo})",
                    ],
                    [
                        'account_id' => $payoutAccount->id,
                        'currency' => $paidCurrency,
                        'debit' => '0.0000',
                        'credit' => $paidAmount,
                        'memo' => $payoutNo,
                    ],
                ];
            }

            $entry = $this->ledgerService->post([
                'entry_date' => $data['payout_date'],
                'description' => "Sub-agent payout {$payoutNo} ({$subAgent->name})",
                'reference_type' => 'commission_payout',
                'lines' => $lines,
            ], $actor);

            /** @var CommissionPayout $payout */
            $payout = CommissionPayout::query()->create([
                'tenant_id' => $tenantId,
                'payout_no' => $payoutNo,
                'sub_agent_id' => $subAgent->id,
                'payout_date' => $data['payout_date'],
                'total_amount' => $totalAmount,
                'currency' => $commissionCurrency,
                'paid_amount' => $paidAmount,
                'paid_currency' => $paidCurrency,
                'exchange_rate_id' => $exchangeRateId,
                'applied_rate' => $appliedRate,
                'payment_method' => $data['payment_method'],
                'payout_account_id' => $payoutAccount->id,
                'reference_no' => isset($data['reference_no']) && trim($data['reference_no']) !== '' ? trim($data['reference_no']) : null,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'journal_entry_id' => $entry->id,
                'created_by' => $actor?->id,
            ]);

            foreach ($allocations as $alloc) {
                CommissionPayoutItem::query()->create([
                    'tenant_id' => $tenantId,
                    'commission_payout_id' => $payout->id,
                    'commission_id' => $alloc['commission']->id,
                    'amount' => $alloc['amount'],
                ]);

                $alloc['commission']->update([
                    'paid_amount' => $alloc['new_paid'],
                    'status' => bccomp($alloc['new_paid'], $alloc['full_amount'], 4) >= 0
                        ? Commission::STATUS_PAID
                        : Commission::STATUS_PARTIAL,
                ]);
            }

            $this->auditLogger->record(
                'commission_payout_created',
                $payout,
                null,
                [
                    'payout_no' => $payoutNo,
                    'sub_agent_id' => $subAgent->id,
                    'total_amount' => $totalAmount,
                    'currency' => $commissionCurrency,
                    'paid_amount' => $paidAmount,
                    'paid_currency' => $paidCurrency,
                    'item_count' => count($allocations),
                    'journal_entry_id' => $entry->id,
                ],
                $actor
            );

            return $payout->load(['subAgent', 'payoutAccount', 'items.commission']);
        });
    }
}
