<?php

namespace App\Domain\Finance\Support;

final class AccountCatalog
{
    public const TYPE_ASSET = 'asset';

    public const TYPE_LIABILITY = 'liability';

    public const TYPE_EQUITY = 'equity';

    public const TYPE_REVENUE = 'revenue';

    public const TYPE_EXPENSE = 'expense';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_ASSET,
        self::TYPE_LIABILITY,
        self::TYPE_EQUITY,
        self::TYPE_REVENUE,
        self::TYPE_EXPENSE,
    ];

    public const BALANCE_DEBIT = 'debit';

    public const BALANCE_CREDIT = 'credit';

    public const CODE_CASH = '1000';

    public const CODE_BANK = '1100';

    public const CODE_CANDIDATE_RECEIVABLES = '1200';

    public const CODE_SUB_AGENT_PAYABLES = '2000';

    public const CODE_DEFERRED_REVENUE = '2100';

    public const CODE_OWNER_EQUITY = '3000';

    public const CODE_FX_CLEARING = '3900';

    public const CODE_SERVICE_REVENUE = '4000';

    public const CODE_COMMISSION_EXPENSE = '5000';

    /** @var list<string> */
    public const NORMAL_BALANCES = [
        self::BALANCE_DEBIT,
        self::BALANCE_CREDIT,
    ];

    public static function normalBalanceFor(string $type): string
    {
        return match ($type) {
            self::TYPE_ASSET, self::TYPE_EXPENSE => self::BALANCE_DEBIT,
            default => self::BALANCE_CREDIT,
        };
    }

    /**
     * Standard starter chart of accounts seeded idempotently for every recruitment agency.
     *
     * @return list<array{
     *     code: string,
     *     name: string,
     *     type: string,
     *     normal_balance: string,
     *     is_system: bool,
     *     description: string
     * }>
     */
    public static function defaultAccounts(): array
    {
        return [
            [
                'code' => '1000',
                'name' => 'Cash on Hand',
                'type' => self::TYPE_ASSET,
                'normal_balance' => self::BALANCE_DEBIT,
                'is_system' => true,
                'description' => 'Branch petty cash and counter collections.',
            ],
            [
                'code' => '1100',
                'name' => 'Bank Accounts',
                'type' => self::TYPE_ASSET,
                'normal_balance' => self::BALANCE_DEBIT,
                'is_system' => true,
                'description' => 'Agency operating and foreign-remittance bank accounts.',
            ],
            [
                'code' => '1200',
                'name' => 'Candidate Receivables',
                'type' => self::TYPE_ASSET,
                'normal_balance' => self::BALANCE_DEBIT,
                'is_system' => true,
                'description' => 'Service fees receivable from candidates.',
            ],
            [
                'code' => '1300',
                'name' => 'Processing Cost Advances',
                'type' => self::TYPE_ASSET,
                'normal_balance' => self::BALANCE_DEBIT,
                'is_system' => true,
                'description' => 'Recoverable medical, biometric, visa, and embassy advances.',
            ],
            [
                'code' => '2000',
                'name' => 'Sub-Agent Payables',
                'type' => self::TYPE_LIABILITY,
                'normal_balance' => self::BALANCE_CREDIT,
                'is_system' => true,
                'description' => 'Commissions owed to sub-agents and field partners.',
            ],
            [
                'code' => '2100',
                'name' => 'Deferred Agency Revenue',
                'type' => self::TYPE_LIABILITY,
                'normal_balance' => self::BALANCE_CREDIT,
                'is_system' => true,
                'description' => 'Candidate deposits received prior to deployment recognition.',
            ],
            [
                'code' => self::CODE_OWNER_EQUITY,
                'name' => 'Owner Equity',
                'type' => self::TYPE_EQUITY,
                'normal_balance' => self::BALANCE_CREDIT,
                'is_system' => true,
                'description' => 'Paid-in capital and retained earnings.',
            ],
            [
                'code' => self::CODE_FX_CLEARING,
                'name' => 'FX Currency Clearing',
                'type' => self::TYPE_EQUITY,
                'normal_balance' => self::BALANCE_CREDIT,
                'is_system' => true,
                'description' => 'Multi-currency Selinger trading clearing account keeping cross-currency journal entries balanced per currency.',
            ],
            [
                'code' => '4000',
                'name' => 'Recruitment Service Revenue',
                'type' => self::TYPE_REVENUE,
                'normal_balance' => self::BALANCE_CREDIT,
                'is_system' => true,
                'description' => 'Recognized overseas placement and recruitment fees.',
            ],
            [
                'code' => '5000',
                'name' => 'Sub-Agent Commission Expense',
                'type' => self::TYPE_EXPENSE,
                'normal_balance' => self::BALANCE_DEBIT,
                'is_system' => true,
                'description' => 'Commission expenses incurred for candidate sourcing.',
            ],
            [
                'code' => '5100',
                'name' => 'Processing & Visa Expense',
                'type' => self::TYPE_EXPENSE,
                'normal_balance' => self::BALANCE_DEBIT,
                'is_system' => true,
                'description' => 'Non-recoverable medical, embassy, BMET, and ticketing costs.',
            ],
        ];
    }
}
