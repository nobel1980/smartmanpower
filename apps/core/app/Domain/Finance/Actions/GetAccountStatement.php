<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Support\AccountCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Generates a chronological account statement per currency with exact bcmath running balances.
 */
final class GetAccountStatement
{
    /**
     * @return array{
     *     account: array{
     *         id: string,
     *         code: string,
     *         name: string,
     *         type: string,
     *         normal_balance: string,
     *         currency: string|null
     *     },
     *     filters: array{from_date: string|null, to_date: string|null, currency: string|null},
     *     statements: list<array{
     *         currency: string,
     *         opening_balance: string,
     *         total_debits: string,
     *         total_credits: string,
     *         closing_balance: string,
     *         lines: list<array{
     *             line_id: string,
     *             journal_entry_id: string,
     *             entry_no: string,
     *             entry_date: string,
     *             description: string,
     *             memo: string|null,
     *             reverses_entry_id: string|null,
     *             debit: string,
     *             credit: string,
     *             running_balance: string
     *         }>
     *     }>
     * }
     */
    public function execute(Account $account, ?string $fromDate = null, ?string $toDate = null, ?string $currency = null): array
    {
        $cleanFrom = $fromDate !== null && trim($fromDate) !== '' ? trim($fromDate) : null;
        $cleanTo = $toDate !== null && trim($toDate) !== '' ? trim($toDate) : null;
        $cleanCurrency = $currency !== null && trim($currency) !== '' ? strtoupper(trim($currency)) : null;

        if ($cleanCurrency !== null) {
            $currencies = [$cleanCurrency];
        } else {
            /** @var list<string> $currencies */
            $currencies = DB::table('journal_lines')
                ->where('tenant_id', $account->tenant_id)
                ->where('account_id', $account->id)
                ->distinct()
                ->orderBy('currency')
                ->pluck('currency')
                ->map(static fn (mixed $value): string => (string) $value)
                ->values()
                ->all();
        }

        $isDebitNormal = $account->normal_balance === AccountCatalog::BALANCE_DEBIT;
        $statements = [];

        foreach ($currencies as $ccy) {
            $openingBalance = '0.0000';

            if ($cleanFrom !== null) {
                $opening = DB::table('journal_lines')
                    ->join('journal_entries', function ($join): void {
                        $join->on('journal_entries.id', '=', 'journal_lines.journal_entry_id')
                            ->on('journal_entries.tenant_id', '=', 'journal_lines.tenant_id');
                    })
                    ->where('journal_lines.tenant_id', $account->tenant_id)
                    ->where('journal_lines.account_id', $account->id)
                    ->where('journal_lines.currency', $ccy)
                    ->whereDate('journal_entries.entry_date', '<', $cleanFrom)
                    ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) AS total_debits')
                    ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) AS total_credits')
                    ->first();

                if ($opening !== null) {
                    /** @var numeric-string $rawOpenDebits */
                    $rawOpenDebits = is_numeric($opening->total_debits) ? (string) $opening->total_debits : '0';
                    /** @var numeric-string $rawOpenCredits */
                    $rawOpenCredits = is_numeric($opening->total_credits) ? (string) $opening->total_credits : '0';
                    $openDebits = bcadd($rawOpenDebits, '0', 4);
                    $openCredits = bcadd($rawOpenCredits, '0', 4);
                    $openingBalance = $isDebitNormal
                        ? bcsub($openDebits, $openCredits, 4)
                        : bcsub($openCredits, $openDebits, 4);
                }
            }

            $linesQuery = DB::table('journal_lines')
                ->join('journal_entries', function ($join): void {
                    $join->on('journal_entries.id', '=', 'journal_lines.journal_entry_id')
                        ->on('journal_entries.tenant_id', '=', 'journal_lines.tenant_id');
                })
                ->where('journal_lines.tenant_id', $account->tenant_id)
                ->where('journal_lines.account_id', $account->id)
                ->where('journal_lines.currency', $ccy)
                ->select([
                    'journal_lines.id as line_id',
                    'journal_lines.journal_entry_id',
                    'journal_lines.debit',
                    'journal_lines.credit',
                    'journal_lines.memo',
                    'journal_entries.entry_no',
                    'journal_entries.entry_date',
                    'journal_entries.description',
                    'journal_entries.reverses_entry_id',
                ])
                ->orderBy('journal_entries.entry_date')
                ->orderBy('journal_entries.posted_at')
                ->orderBy('journal_entries.id')
                ->orderBy('journal_lines.line_no');

            if ($cleanFrom !== null) {
                $linesQuery->whereDate('journal_entries.entry_date', '>=', $cleanFrom);
            }

            if ($cleanTo !== null) {
                $linesQuery->whereDate('journal_entries.entry_date', '<=', $cleanTo);
            }

            $rawLines = $linesQuery->get();

            $running = $openingBalance;
            $totalDebits = '0.0000';
            $totalCredits = '0.0000';
            $lines = [];

            foreach ($rawLines as $raw) {
                /** @var numeric-string $rawDebit */
                $rawDebit = is_numeric($raw->debit) ? (string) $raw->debit : '0';
                /** @var numeric-string $rawCredit */
                $rawCredit = is_numeric($raw->credit) ? (string) $raw->credit : '0';
                $debit = bcadd($rawDebit, '0', 4);
                $credit = bcadd($rawCredit, '0', 4);

                $delta = $isDebitNormal
                    ? bcsub($debit, $credit, 4)
                    : bcsub($credit, $debit, 4);

                $running = bcadd($running, $delta, 4);
                $totalDebits = bcadd($totalDebits, $debit, 4);
                $totalCredits = bcadd($totalCredits, $credit, 4);

                $lines[] = [
                    'line_id' => (string) $raw->line_id,
                    'journal_entry_id' => (string) $raw->journal_entry_id,
                    'entry_no' => (string) $raw->entry_no,
                    'entry_date' => substr((string) $raw->entry_date, 0, 10),
                    'description' => (string) $raw->description,
                    'memo' => $raw->memo !== null ? (string) $raw->memo : null,
                    'reverses_entry_id' => $raw->reverses_entry_id !== null ? (string) $raw->reverses_entry_id : null,
                    'debit' => $debit,
                    'credit' => $credit,
                    'running_balance' => $running,
                ];
            }

            $statements[] = [
                'currency' => $ccy,
                'opening_balance' => $openingBalance,
                'total_debits' => $totalDebits,
                'total_credits' => $totalCredits,
                'closing_balance' => $running,
                'lines' => $lines,
            ];
        }

        return [
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'normal_balance' => $account->normal_balance,
                'currency' => $account->currency,
            ],
            'filters' => [
                'from_date' => $cleanFrom,
                'to_date' => $cleanTo,
                'currency' => $cleanCurrency,
            ],
            'statements' => $statements,
        ];
    }
}
