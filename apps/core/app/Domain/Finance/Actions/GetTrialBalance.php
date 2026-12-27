<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\AccountCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Generates an exact multi-currency trial balance using PostgreSQL NUMERIC(18,4)
 * aggregations and bcmath totals (zero floating-point arithmetic).
 */
final class GetTrialBalance
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return array{
     *     filters: array{from_date: string|null, as_of_date: string|null, currency: string|null},
     *     rows: list<array{
     *         account_id: string,
     *         account_code: string,
     *         account_name: string,
     *         account_type: string,
     *         normal_balance: string,
     *         currency: string,
     *         total_debits: string,
     *         total_credits: string,
     *         ending_balance: string,
     *         net_debit: string,
     *         net_credit: string
     *     }>,
     *     totals_by_currency: list<array{
     *         currency: string,
     *         total_debits: string,
     *         total_credits: string,
     *         total_net_debits: string,
     *         total_net_credits: string,
     *         is_balanced: bool
     *     }>
     * }
     */
    public function execute(?string $fromDate = null, ?string $asOfDate = null, ?string $currency = null): array
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('GetTrialBalance requires an active tenant context.');
        }

        $normalizedCurrency = $currency !== null && trim($currency) !== ''
            ? strtoupper(trim($currency))
            : null;

        $query = DB::table('journal_lines')
            ->join('journal_entries', function ($join): void {
                $join->on('journal_entries.id', '=', 'journal_lines.journal_entry_id')
                    ->on('journal_entries.tenant_id', '=', 'journal_lines.tenant_id');
            })
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.tenant_id', '=', 'journal_lines.tenant_id');
            })
            ->where('journal_lines.tenant_id', $tenantId)
            ->select([
                'accounts.id as account_id',
                'accounts.code as account_code',
                'accounts.name as account_name',
                'accounts.type as account_type',
                'accounts.normal_balance as normal_balance',
                'journal_lines.currency as currency',
            ])
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) AS total_debits')
            ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) AS total_credits')
            ->groupBy([
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.type',
                'accounts.normal_balance',
                'journal_lines.currency',
            ])
            ->orderBy('accounts.code')
            ->orderBy('journal_lines.currency');

        if ($fromDate !== null && trim($fromDate) !== '') {
            $query->whereDate('journal_entries.entry_date', '>=', trim($fromDate));
        }

        if ($asOfDate !== null && trim($asOfDate) !== '') {
            $query->whereDate('journal_entries.entry_date', '<=', trim($asOfDate));
        }

        if ($normalizedCurrency !== null) {
            $query->where('journal_lines.currency', $normalizedCurrency);
        }

        $rawRows = $query->get();

        $rows = [];
        $totalsMap = [];

        foreach ($rawRows as $raw) {
            /** @var numeric-string $rawTotalDebits */
            $rawTotalDebits = is_numeric($raw->total_debits) ? (string) $raw->total_debits : '0';
            /** @var numeric-string $rawTotalCredits */
            $rawTotalCredits = is_numeric($raw->total_credits) ? (string) $raw->total_credits : '0';
            $totalDebits = bcadd($rawTotalDebits, '0', 4);
            $totalCredits = bcadd($rawTotalCredits, '0', 4);
            $normalBalance = (string) $raw->normal_balance;
            $rowCurrency = (string) $raw->currency;

            $diffDebitMinusCredit = bcsub($totalDebits, $totalCredits, 4);
            $endingBalance = $normalBalance === AccountCatalog::BALANCE_DEBIT
                ? $diffDebitMinusCredit
                : bcsub($totalCredits, $totalDebits, 4);

            $netDebit = bccomp($diffDebitMinusCredit, '0.0000', 4) > 0 ? $diffDebitMinusCredit : '0.0000';
            $netCredit = bccomp($diffDebitMinusCredit, '0.0000', 4) < 0 ? bcsub('0.0000', $diffDebitMinusCredit, 4) : '0.0000';

            $rows[] = [
                'account_id' => (string) $raw->account_id,
                'account_code' => (string) $raw->account_code,
                'account_name' => (string) $raw->account_name,
                'account_type' => (string) $raw->account_type,
                'normal_balance' => $normalBalance,
                'currency' => $rowCurrency,
                'total_debits' => $totalDebits,
                'total_credits' => $totalCredits,
                'ending_balance' => $endingBalance,
                'net_debit' => $netDebit,
                'net_credit' => $netCredit,
            ];

            if (! isset($totalsMap[$rowCurrency])) {
                $totalsMap[$rowCurrency] = [
                    'currency' => $rowCurrency,
                    'total_debits' => '0.0000',
                    'total_credits' => '0.0000',
                    'total_net_debits' => '0.0000',
                    'total_net_credits' => '0.0000',
                ];
            }

            $totalsMap[$rowCurrency]['total_debits'] = bcadd($totalsMap[$rowCurrency]['total_debits'], $totalDebits, 4);
            $totalsMap[$rowCurrency]['total_credits'] = bcadd($totalsMap[$rowCurrency]['total_credits'], $totalCredits, 4);
            $totalsMap[$rowCurrency]['total_net_debits'] = bcadd($totalsMap[$rowCurrency]['total_net_debits'], $netDebit, 4);
            $totalsMap[$rowCurrency]['total_net_credits'] = bcadd($totalsMap[$rowCurrency]['total_net_credits'], $netCredit, 4);
        }

        ksort($totalsMap);

        $totalsByCurrency = [];
        foreach ($totalsMap as $summary) {
            $totalsByCurrency[] = [
                'currency' => $summary['currency'],
                'total_debits' => $summary['total_debits'],
                'total_credits' => $summary['total_credits'],
                'total_net_debits' => $summary['total_net_debits'],
                'total_net_credits' => $summary['total_net_credits'],
                'is_balanced' => bccomp($summary['total_debits'], $summary['total_credits'], 4) === 0
                    && bccomp($summary['total_net_debits'], $summary['total_net_credits'], 4) === 0,
            ];
        }

        return [
            'filters' => [
                'from_date' => $fromDate !== null && trim($fromDate) !== '' ? trim($fromDate) : null,
                'as_of_date' => $asOfDate !== null && trim($asOfDate) !== '' ? trim($asOfDate) : null,
                'currency' => $normalizedCurrency,
            ],
            'rows' => $rows,
            'totals_by_currency' => $totalsByCurrency,
        ];
    }
}
