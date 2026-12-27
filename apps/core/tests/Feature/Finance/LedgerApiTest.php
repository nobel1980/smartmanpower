<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Finance\Actions\GetAccountStatement;
use App\Domain\Finance\Actions\GetTrialBalance;
use App\Domain\Finance\Actions\SeedDefaultChartOfAccounts;
use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Models\JournalLine;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function ledgerHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeLedgerUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

it('enforces three-layer immutability on journal entries and lines', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'ledger-immutable']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $admin = makeLedgerUser($tenant, RoleCatalog::AGENCY_ADMIN);

    $entry = app(TenantContext::class)->runAs($tenant, function () use ($admin): JournalEntry {
        $cash = Account::query()->where('code', '1000')->firstOrFail();
        $equity = Account::query()->where('code', '3000')->firstOrFail();

        return app(LedgerService::class)->post([
            'entry_date' => '2026-12-01',
            'description' => 'Immutability test entry',
            'lines' => [
                ['account_id' => $cash->id, 'currency' => 'BDT', 'debit' => '1500.2500', 'credit' => '0.0000'],
                ['account_id' => $equity->id, 'currency' => 'BDT', 'debit' => '0.0000', 'credit' => '1500.2500'],
            ],
        ], $admin);
    });

    /** @var JournalLine $line */
    $line = $entry->lines->first();

    // Layer 1: Eloquent model guards throw LogicException
    app(TenantContext::class)->runAs($tenant, function () use ($entry, $line): void {
        expect(fn () => $entry->update(['description' => 'Tampered']))->toThrow(LogicException::class);
        expect(fn () => $entry->delete())->toThrow(LogicException::class);
        expect(fn () => $line->update(['debit' => '9999.0000']))->toThrow(LogicException::class);
        expect(fn () => $line->delete())->toThrow(LogicException::class);
    });

    // Layer 2: app_runtime SQL role has UPDATE/DELETE revoked (each failure in its own tx so 25P02 does not cascade)
    foreach ([
        ['UPDATE journal_entries SET description = ? WHERE id = ?', ['Hack', $entry->id]],
        ['DELETE FROM journal_entries WHERE id = ?', [$entry->id]],
        ['UPDATE journal_lines SET debit = 999 WHERE id = ?', [$line->id]],
        ['DELETE FROM journal_lines WHERE id = ?', [$line->id]],
    ] as [$sql, $bindings]) {
        expect(fn () => app(TenantContext::class)->runAs(
            $tenant,
            fn () => DB::statement($sql, $bindings)
        ))->toThrow(QueryException::class);
    }

    // Layer 3: app_migrator (owner) blocked by app.forbid_mutation() trigger (with app.current_tenant set under FORCE RLS)
    foreach ([
        ['UPDATE journal_entries SET description = ? WHERE id = ?', ['OwnerHack', $entry->id]],
        ['DELETE FROM journal_entries WHERE id = ?', [$entry->id]],
        ['UPDATE journal_lines SET debit = 999 WHERE id = ?', [$line->id]],
        ['DELETE FROM journal_lines WHERE id = ?', [$line->id]],
    ] as [$sql, $bindings]) {
        expect(fn () => DB::connection('pgsql_migrator')->transaction(function () use ($tenant, $sql, $bindings): void {
            DB::connection('pgsql_migrator')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);
            DB::connection('pgsql_migrator')->statement($sql, $bindings);
        }))->toThrow(QueryException::class);
    }

    // Confirm row remains intact after all mutation attempts.
    $intact = app(TenantContext::class)->runAs($tenant, fn (): ?JournalEntry => JournalEntry::query()->find($entry->id));
    expect($intact)->not->toBeNull()
        ->and($intact?->description)->toBe('Immutability test entry');
});

it('rejects unbalanced, invalid, and multi-currency mismatched postings and deduplicates idempotency keys', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'ledger-validate']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $accountant = makeLedgerUser($tenant, RoleCatalog::ACCOUNTANT);
    $host = ledgerHost($tenant->slug);

    $accounts = app(TenantContext::class)->runAs($tenant, fn (): array => [
        'cash' => Account::query()->where('code', '1000')->firstOrFail()->id,
        'bank' => Account::query()->where('code', '1100')->firstOrFail()->id,
        'revenue' => Account::query()->where('code', '4000')->firstOrFail()->id,
    ]);

    Sanctum::actingAs($accountant);

    // Off by 0.0001 BDT -> 422, 0 rows persisted
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-12-02',
        'description' => 'Unbalanced micro diff',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'BDT', 'debit' => '100.0001', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'BDT', 'debit' => '0', 'credit' => '100.0000'],
        ],
    ])->assertUnprocessable();

    // Multi-currency: BDT balances, SAR off by 0.0001 -> 422
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-12-02',
        'description' => 'Multi-currency mismatch',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'BDT', 'debit' => '500.0000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'BDT', 'debit' => '0', 'credit' => '500.0000'],
            ['account_id' => $accounts['bank'], 'currency' => 'SAR', 'debit' => '250.0000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'SAR', 'debit' => '0', 'credit' => '250.0001'],
        ],
    ])->assertUnprocessable();

    // Both debit and credit positive on same line -> 422
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-12-02',
        'description' => 'Double sided line',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'BDT', 'debit' => '100', 'credit' => '50'],
            ['account_id' => $accounts['revenue'], 'currency' => 'BDT', 'debit' => '0', 'credit' => '50'],
        ],
    ])->assertUnprocessable();

    // Single line -> 422
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-12-02',
        'description' => 'Single line',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'BDT', 'debit' => '100', 'credit' => '0'],
        ],
    ])->assertUnprocessable();

    // Negative amount -> 422
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-12-02',
        'description' => 'Negative debit',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'BDT', 'debit' => '-10.0000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'BDT', 'debit' => '0', 'credit' => '-10.0000'],
        ],
    ])->assertUnprocessable();

    $countAfterRejects = app(TenantContext::class)->runAs($tenant, fn (): int => JournalEntry::query()->count());
    expect($countAfterRejects)->toBe(0);

    // Valid idempotent posting repeated twice returns the same entry ID
    $payload = [
        'entry_date' => '2026-12-02',
        'description' => 'Valid recruitment fee',
        'idempotency_key' => 'idem-fee-001',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'BDT', 'debit' => '12500.5000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'BDT', 'debit' => '0', 'credit' => '12500.5000'],
        ],
    ];

    $first = postJson("{$host}/api/v1/finance/journal-entries", $payload)->assertCreated()->json('data.id');
    $second = postJson("{$host}/api/v1/finance/journal-entries", $payload)->assertCreated()->json('data.id');

    expect($second)->toBe($first);

    $countAfterIdem = app(TenantContext::class)->runAs($tenant, fn (): int => JournalEntry::query()->count());
    expect($countAfterIdem)->toBe(1);

    // Deactivate account and verify posting rejected
    putJson("{$host}/api/v1/finance/accounts/{$accounts['bank']}", ['is_active' => false])->assertOk();
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-12-03',
        'description' => 'Post to inactive bank',
        'lines' => [
            ['account_id' => $accounts['bank'], 'currency' => 'BDT', 'debit' => '100.0000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'BDT', 'debit' => '0', 'credit' => '100.0000'],
        ],
    ])->assertUnprocessable();
});

it('handles reversals, prevents double-reversals, and enforces fiscal period locks with audit logs', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'ledger-periods']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $admin = makeLedgerUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = ledgerHost($tenant->slug);

    $accounts = app(TenantContext::class)->runAs($tenant, fn (): array => [
        'cash' => Account::query()->where('code', '1000')->firstOrFail()->id,
        'revenue' => Account::query()->where('code', '4000')->firstOrFail()->id,
    ]);

    Sanctum::actingAs($admin);

    $entryId = postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-11-15',
        'description' => 'Candidate service deposit',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'SAR', 'debit' => '4500.7500', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'SAR', 'debit' => '0', 'credit' => '4500.7500'],
        ],
    ])->assertCreated()->json('data.id');

    // Create & lock November period
    $periodId = postJson("{$host}/api/v1/finance/periods", [
        'name' => '2026-11',
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-30',
    ])->assertCreated()->json('data.id');

    postJson("{$host}/api/v1/finance/periods/{$periodId}/lock", ['reason' => 'Month-end close'])
        ->assertOk()
        ->assertJsonPath('data.status', FiscalPeriod::STATUS_LOCKED);

    // Posting inside locked period -> 422
    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-11-20',
        'description' => 'Blocked entry in locked month',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'SAR', 'debit' => '100.0000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'SAR', 'debit' => '0', 'credit' => '100.0000'],
        ],
    ])->assertUnprocessable();

    // Reversing with date inside locked period -> 422
    postJson("{$host}/api/v1/finance/journal-entries/{$entryId}/reverse", [
        'entry_date' => '2026-11-28',
        'reason' => 'Should be blocked',
    ])->assertUnprocessable();

    // Reversing with date outside locked period (December) -> succeeds
    $reversalId = postJson("{$host}/api/v1/finance/journal-entries/{$entryId}/reverse", [
        'entry_date' => '2026-12-02',
        'reason' => 'Wrong employer account',
    ])->assertCreated()
        ->assertJsonPath('data.reverses_entry_id', $entryId)
        ->json('data.id');

    // Double reversal -> 422
    postJson("{$host}/api/v1/finance/journal-entries/{$entryId}/reverse", [
        'entry_date' => '2026-12-03',
        'reason' => 'Duplicate attempt',
    ])->assertUnprocessable();

    // Reversing a reversal -> 422
    postJson("{$host}/api/v1/finance/journal-entries/{$reversalId}/reverse", [
        'entry_date' => '2026-12-03',
        'reason' => 'Reverse reversal attempt',
    ])->assertUnprocessable();

    // Trial balance nets to 0.0000 across original + reversal
    $tb = getJson("{$host}/api/v1/finance/trial-balance")->assertOk()->json('data');
    expect($tb['totals_by_currency'][0]['is_balanced'])->toBeTrue();
    expect($tb['totals_by_currency'][0]['total_net_debits'])->toBe('0.0000');
    expect($tb['totals_by_currency'][0]['total_net_credits'])->toBe('0.0000');

    // Unlock November period and verify posting resumes
    postJson("{$host}/api/v1/finance/periods/{$periodId}/unlock", ['reason' => 'Auditor adjustment'])
        ->assertOk()
        ->assertJsonPath('data.status', FiscalPeriod::STATUS_OPEN);

    postJson("{$host}/api/v1/finance/journal-entries", [
        'entry_date' => '2026-11-20',
        'description' => 'Adjustment after unlock',
        'lines' => [
            ['account_id' => $accounts['cash'], 'currency' => 'SAR', 'debit' => '50.0000', 'credit' => '0'],
            ['account_id' => $accounts['revenue'], 'currency' => 'SAR', 'debit' => '0', 'credit' => '50.0000'],
        ],
    ])->assertCreated();

    $auditEvents = app(TenantContext::class)->runAs(
        $tenant,
        fn (): array => AuditLog::query()->pluck('event')->all()
    );
    expect($auditEvents)->toContain('journal_posted', 'journal_reversed', 'fiscal_period_locked', 'fiscal_period_unlocked');
});

it('maintains exact multi-currency balance invariants across random posting and reversal sequences', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'ledger-property']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $admin = makeLedgerUser($tenant, RoleCatalog::AGENCY_ADMIN);

    $currencies = ['BDT', 'SAR', 'USD', 'AED'];
    mt_srand(32026);

    app(TenantContext::class)->runAs($tenant, function () use ($admin, $currencies): void {
        $ledger = app(LedgerService::class);
        $accounts = Account::query()->orderBy('code')->get();
        $accountIds = $accounts->pluck('id')->all();
        $unreversedEntries = [];

        for ($i = 0; $i < 40; $i++) {
            $day = sprintf('2026-%02d-%02d', mt_rand(1, 12), mt_rand(1, 28));
            $currencyCount = mt_rand(1, 2);
            /** @var list<string> $chosenCurrencies */
            $chosenCurrencies = [];
            for ($c = 0; $c < $currencyCount; $c++) {
                $pick = $currencies[mt_rand(0, count($currencies) - 1)];
                if (! in_array($pick, $chosenCurrencies, true)) {
                    $chosenCurrencies[] = $pick;
                }
            }

            $lines = [];
            foreach ($chosenCurrencies as $ccy) {
                $totalMinor = mt_rand(1000, 99999999);
                $debitParts = mt_rand(1, 2);
                $creditParts = mt_rand(1, 2);

                $rem = $totalMinor;
                for ($d = 0; $d < $debitParts; $d++) {
                    $part = $d === $debitParts - 1 ? $rem : mt_rand(1, max(1, $rem - ($debitParts - $d - 1)));
                    $rem -= $part;
                    $lines[] = [
                        'account_id' => $accountIds[mt_rand(0, count($accountIds) - 1)],
                        'currency' => $ccy,
                        'debit' => bcdiv((string) $part, '10000', 4),
                        'credit' => '0.0000',
                    ];
                }

                $rem = $totalMinor;
                for ($k = 0; $k < $creditParts; $k++) {
                    $part = $k === $creditParts - 1 ? $rem : mt_rand(1, max(1, $rem - ($creditParts - $k - 1)));
                    $rem -= $part;
                    $lines[] = [
                        'account_id' => $accountIds[mt_rand(0, count($accountIds) - 1)],
                        'currency' => $ccy,
                        'debit' => '0.0000',
                        'credit' => bcdiv((string) $part, '10000', 4),
                    ];
                }
            }

            $entry = $ledger->post([
                'entry_date' => $day,
                'description' => "Randomized test entry #{$i}",
                'lines' => $lines,
            ], $admin);

            $unreversedEntries[] = $entry;

            // Randomly reverse ~25% of previously unreversed entries
            if (count($unreversedEntries) > 1 && mt_rand(1, 4) === 1) {
                $pickIdx = mt_rand(0, count($unreversedEntries) - 1);
                $target = $unreversedEntries[$pickIdx];
                array_splice($unreversedEntries, $pickIdx, 1);

                $ledger->reverse($target, $day, "Random reversal #{$i}", $admin);
            }
        }

        // Invariant 1: Trial Balance balances exactly per currency
        $trialBalance = app(GetTrialBalance::class)->execute();
        expect($trialBalance['totals_by_currency'])->not->toBeEmpty();

        foreach ($trialBalance['totals_by_currency'] as $tot) {
            expect($tot['is_balanced'])->toBeTrue();
            /** @var numeric-string $totDebits */
            $totDebits = $tot['total_debits'];
            /** @var numeric-string $totCredits */
            $totCredits = $tot['total_credits'];
            /** @var numeric-string $totNetDebits */
            $totNetDebits = $tot['total_net_debits'];
            /** @var numeric-string $totNetCredits */
            $totNetCredits = $tot['total_net_credits'];
            expect(bccomp($totDebits, $totCredits, 4))->toBe(0);
            expect(bccomp($totNetDebits, $totNetCredits, 4))->toBe(0);
        }

        // Invariant 2: Every account statement satisfies opening + signed net === closing
        $statementAction = app(GetAccountStatement::class);
        foreach ($accounts as $account) {
            $stmt = $statementAction->execute($account, '2026-04-01', '2026-12-31');
            $isDebitNormal = $account->normal_balance === AccountCatalog::BALANCE_DEBIT;

            foreach ($stmt['statements'] as $block) {
                /** @var numeric-string $opening */
                $opening = $block['opening_balance'];
                /** @var numeric-string $debits */
                $debits = $block['total_debits'];
                /** @var numeric-string $credits */
                $credits = $block['total_credits'];
                /** @var numeric-string $closing */
                $closing = $block['closing_balance'];

                $net = $isDebitNormal ? bcsub($debits, $credits, 4) : bcsub($credits, $debits, 4);
                expect(bccomp(bcadd($opening, $net, 4), $closing, 4))->toBe(0);

                if ($block['lines'] !== []) {
                    $lastLine = $block['lines'][count($block['lines']) - 1];
                    expect($lastLine['running_balance'])->toBe($closing);
                }
            }
        }
    });
});

it('enforces RBAC across all five agency roles on finance endpoints', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'ledger-rbac']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $host = ledgerHost($tenant->slug);

    $admin = makeLedgerUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $accountant = makeLedgerUser($tenant, RoleCatalog::ACCOUNTANT);
    $recruiter = makeLedgerUser($tenant, RoleCatalog::RECRUITER);
    $processor = makeLedgerUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $agent = makeLedgerUser($tenant, RoleCatalog::FIELD_AGENT);

    $accountId = app(TenantContext::class)->runAs(
        $tenant,
        fn (): string => Account::query()->where('code', '1000')->firstOrFail()->id
    );

    foreach ([$admin, $accountant] as $allowed) {
        Sanctum::actingAs($allowed);
        getJson("{$host}/api/v1/finance/accounts")->assertOk();
        getJson("{$host}/api/v1/finance/journal-entries")->assertOk();
        getJson("{$host}/api/v1/finance/periods")->assertOk();
        getJson("{$host}/api/v1/finance/trial-balance")->assertOk();
        getJson("{$host}/api/v1/finance/accounts/{$accountId}/statement")->assertOk();
    }

    foreach ([$recruiter, $processor, $agent] as $denied) {
        Sanctum::actingAs($denied);
        getJson("{$host}/api/v1/finance/accounts")->assertForbidden();
        postJson("{$host}/api/v1/finance/accounts", ['code' => '9999', 'name' => 'No', 'type' => 'asset'])->assertForbidden();
        getJson("{$host}/api/v1/finance/journal-entries")->assertForbidden();
        postJson("{$host}/api/v1/finance/journal-entries", ['entry_date' => '2026-12-01', 'description' => 'No', 'lines' => []])->assertForbidden();
        getJson("{$host}/api/v1/finance/periods")->assertForbidden();
        getJson("{$host}/api/v1/finance/trial-balance")->assertForbidden();
        getJson("{$host}/api/v1/finance/accounts/{$accountId}/statement")->assertForbidden();
    }
});

it('prevents cross-tenant access to ledger records via HTTP and raw SQL', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'ledger-iso-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'ledger-iso-b']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenantA);
    app(SeedDefaultChartOfAccounts::class)->execute($tenantB);

    $adminA = makeLedgerUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeLedgerUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $bFixture = app(TenantContext::class)->runAs($tenantB, function () use ($tenantB, $adminB): array {
        $cash = Account::query()->where('code', '1000')->firstOrFail();
        $equity = Account::query()->where('code', '3000')->firstOrFail();
        $period = FiscalPeriod::query()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'B-2026-12',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'status' => FiscalPeriod::STATUS_OPEN,
        ]);
        $entry = app(LedgerService::class)->post([
            'entry_date' => '2026-12-05',
            'description' => 'Tenant B confidential capital',
            'lines' => [
                ['account_id' => $cash->id, 'currency' => 'BDT', 'debit' => '75000.0000', 'credit' => '0.0000'],
                ['account_id' => $equity->id, 'currency' => 'BDT', 'debit' => '0.0000', 'credit' => '75000.0000'],
            ],
        ], $adminB);

        return [
            'account_id' => $cash->id,
            'period_id' => $period->id,
            'entry_id' => $entry->id,
        ];
    });

    // HTTP isolation: Tenant A cannot see or act on Tenant B's records
    Sanctum::actingAs($adminA);
    $hostA = ledgerHost($tenantA->slug);

    getJson("{$hostA}/api/v1/finance/accounts/{$bFixture['account_id']}")->assertNotFound();
    putJson("{$hostA}/api/v1/finance/accounts/{$bFixture['account_id']}", ['name' => 'Hijack'])->assertNotFound();
    getJson("{$hostA}/api/v1/finance/accounts/{$bFixture['account_id']}/statement")->assertNotFound();
    getJson("{$hostA}/api/v1/finance/journal-entries/{$bFixture['entry_id']}")->assertNotFound();
    postJson("{$hostA}/api/v1/finance/journal-entries/{$bFixture['entry_id']}/reverse", [
        'entry_date' => '2026-12-06',
        'reason' => 'Cross-tenant hijack',
    ])->assertNotFound();
    postJson("{$hostA}/api/v1/finance/periods/{$bFixture['period_id']}/lock", [])->assertNotFound();

    // Tenant A trial balance does not include Tenant B's entries
    $tbA = getJson("{$hostA}/api/v1/finance/trial-balance")->assertOk()->json('data');
    expect($tbA['rows'])->toBeEmpty();

    // Raw SQL RLS check: unset tenant context returns 0 rows on all 4 ledger tables
    app(TenantContext::class)->clear();
    expect(DB::table('accounts')->count())->toBe(0);
    expect(DB::table('fiscal_periods')->count())->toBe(0);
    expect(DB::table('journal_entries')->count())->toBe(0);
    expect(DB::table('journal_lines')->count())->toBe(0);

    // Raw SQL RLS check under Tenant A cannot see Tenant B's rows
    app(TenantContext::class)->runAs($tenantA, function () use ($bFixture): void {
        expect(DB::table('accounts')->where('id', $bFixture['account_id'])->count())->toBe(0);
        expect(DB::table('fiscal_periods')->where('id', $bFixture['period_id'])->count())->toBe(0);
        expect(DB::table('journal_entries')->where('id', $bFixture['entry_id'])->count())->toBe(0);
        expect(DB::table('journal_lines')->where('journal_entry_id', $bFixture['entry_id'])->count())->toBe(0);
    });
})->group('tenant-leakage');
