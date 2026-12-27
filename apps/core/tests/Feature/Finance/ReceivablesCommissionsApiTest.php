<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Finance\Actions\GetTrialBalance;
use App\Domain\Finance\Actions\SeedDefaultChartOfAccounts;
use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\CandidateRefund;
use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Domain\Recruitment\Actions\TransitionApplicationStage;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Domain\Recruitment\Models\StageTransition;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function rcvHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeRcvUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

it('drives receivables, FX receipts, failed-visa refunds, and revenue recognition through the balanced ledger', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'rcv-flow']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $accountant = makeRcvUser($tenant, RoleCatalog::ACCOUNTANT);
    $host = rcvHost($tenant->slug);

    $fixture = app(TenantContext::class)->runAs($tenant, fn (): array => [
        'candidate_id' => Candidate::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $accountant->id])->id,
        'cash_id' => Account::query()->where('code', AccountCatalog::CODE_CASH)->firstOrFail()->id,
        'bank_id' => Account::query()->where('code', AccountCatalog::CODE_BANK)->firstOrFail()->id,
    ]);

    Sanctum::actingAs($accountant);

    // 1. Create receivable with 2 installments summing to BDT 120000.0000
    $recvId = postJson("{$host}/api/v1/finance/receivables", [
        'candidate_id' => $fixture['candidate_id'],
        'issue_date' => '2026-12-01',
        'currency' => 'BDT',
        'total_amount' => '120000.0000',
        'installments' => [
            ['label' => 'Deposit', 'due_date' => '2026-12-05', 'amount' => '40000.0000'],
            ['label' => 'Final balance', 'due_date' => '2026-12-20', 'amount' => '80000.0000'],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.status', CandidateReceivable::STATUS_OPEN)
        ->json('data.id');

    // Mismatched schedule rejected
    postJson("{$host}/api/v1/finance/receivables", [
        'candidate_id' => $fixture['candidate_id'],
        'issue_date' => '2026-12-01',
        'currency' => 'BDT',
        'total_amount' => '10000.0000',
        'installments' => [
            ['label' => 'Wrong sum', 'due_date' => '2026-12-05', 'amount' => '9000.0000'],
        ],
    ])->assertUnprocessable();

    // 2. Same-currency partial cash receipt
    postJson("{$host}/api/v1/finance/receivables/{$recvId}/receipts", [
        'receipt_date' => '2026-12-05',
        'paid_amount' => '40000.0000',
        'paid_currency' => 'BDT',
        'payment_method' => 'cash',
        'deposit_account_id' => $fixture['cash_id'],
    ])->assertCreated();

    $afterPartial = getJson("{$host}/api/v1/finance/receivables/{$recvId}")->assertOk()->json('data');
    expect($afterPartial['status'])->toBe(CandidateReceivable::STATUS_PARTIAL)
        ->and($afterPartial['schedule_items'][0]['status'])->toBe('paid')
        ->and($afterPartial['schedule_items'][1]['status'])->toBe('pending');

    // 3. Store FX rate SAR -> BDT = 32.00000000 and settle remaining BDT 80000 using SAR 2500
    postJson("{$host}/api/v1/finance/exchange-rates", [
        'base_currency' => 'SAR',
        'quote_currency' => 'BDT',
        'rate' => '32.00000000',
        'effective_date' => '2026-12-01',
        'source' => 'manual',
    ])->assertCreated();

    // Overpayment rejected
    postJson("{$host}/api/v1/finance/receivables/{$recvId}/receipts", [
        'receipt_date' => '2026-12-10',
        'paid_amount' => '3000.0000',
        'paid_currency' => 'SAR',
        'payment_method' => 'bank',
        'deposit_account_id' => $fixture['bank_id'],
    ])->assertUnprocessable();

    postJson("{$host}/api/v1/finance/receivables/{$recvId}/receipts", [
        'receipt_date' => '2026-12-10',
        'paid_amount' => '2500.0000',
        'paid_currency' => 'SAR',
        'payment_method' => 'bank',
        'deposit_account_id' => $fixture['bank_id'],
    ])->assertCreated()
        ->assertJsonPath('data.amount', '80000.0000')
        ->assertJsonPath('data.paid_amount', '2500.0000')
        ->assertJsonPath('data.paid_currency', 'SAR');

    $afterFull = getJson("{$host}/api/v1/finance/receivables/{$recvId}")->assertOk()->json('data');
    expect($afterFull['status'])->toBe(CandidateReceivable::STATUS_PAID)
        ->and($afterFull['remaining_amount'])->toBe('0.0000');

    // 4. Failed-visa refund workflow (capped at paid amount)
    postJson("{$host}/api/v1/finance/refunds", [
        'candidate_receivable_id' => $recvId,
        'refund_date' => '2026-12-15',
        'amount' => '125000.0000',
        'reason_type' => CandidateRefund::REASON_VISA_FAILED,
        'reason' => 'Exceeds paid',
        'payout_account_id' => $fixture['bank_id'],
    ])->assertUnprocessable();

    $refundId = postJson("{$host}/api/v1/finance/refunds", [
        'candidate_receivable_id' => $recvId,
        'refund_date' => '2026-12-15',
        'amount' => '50000.0000',
        'reason_type' => CandidateRefund::REASON_VISA_FAILED,
        'reason' => 'Embassy visa rejected',
        'payout_account_id' => $fixture['bank_id'],
    ])->assertCreated()->json('data.id');

    postJson("{$host}/api/v1/finance/refunds/{$refundId}/approve")->assertOk();
    postJson("{$host}/api/v1/finance/refunds/{$refundId}/pay", ['payout_date' => '2026-12-16'])
        ->assertOk()
        ->assertJsonPath('data.status', CandidateRefund::STATUS_PAID);

    // 5. Recognize remaining net collected balance (BDT 70000)
    postJson("{$host}/api/v1/finance/receivables/{$recvId}/recognize", [
        'recognition_date' => '2026-12-20',
    ])->assertOk();

    // 6. Trial balance strictly balanced across BOTH BDT and SAR
    $tb = app(TenantContext::class)->runAs($tenant, fn (): array => app(GetTrialBalance::class)->execute());
    expect($tb['totals_by_currency'])->toHaveCount(2);
    foreach ($tb['totals_by_currency'] as $tot) {
        expect($tot['is_balanced'])->toBeTrue();
    }
});

it('handles fixed, percent, auto per-stage commissions, reversals, and batch FX payouts', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'comm-flow']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $admin = makeRcvUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = rcvHost($tenant->slug);
    $pipeline = app(SeedDefaultPipeline::class)->execute($tenant);

    $fixture = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $pipeline): array {
        $agent = SubAgent::factory()->create(['tenant_id' => $tenant->id]);
        $candidate = Candidate::factory()->create([
            'tenant_id' => $tenant->id,
            'sub_agent_id' => $agent->id,
            'created_by' => $admin->id,
        ]);
        $emp = Employer::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $admin->id]);
        $demand = Demand::factory()->create(['tenant_id' => $tenant->id, 'employer_id' => $emp->id, 'created_by' => $admin->id]);
        $pos = DemandPosition::factory()->create(['tenant_id' => $tenant->id, 'demand_id' => $demand->id]);
        $stages = $pipeline->stages()->orderBy('position')->get();
        /** @var PipelineStage $fromStage */
        $fromStage = $stages->get(0);
        /** @var PipelineStage $toStage */
        $toStage = $stages->get(1);

        StageTransition::query()->firstOrCreate([
            'tenant_id' => $tenant->id,
            'pipeline_definition_id' => $pipeline->id,
            'from_stage_id' => $fromStage->id,
            'to_stage_id' => $toStage->id,
        ], [
            'required_fields' => [],
            'required_documents' => [],
            'require_verified_documents' => false,
            'allowed_roles' => [],
            'auto_tasks' => [],
            'requires_note' => false,
            'is_active' => true,
        ]);

        $app = Application::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $candidate->id,
            'demand_id' => $demand->id,
            'demand_position_id' => $pos->id,
            'pipeline_definition_id' => $pipeline->id,
            'current_stage_id' => $fromStage->id,
            'created_by' => $admin->id,
        ]);

        return [
            'agent_id' => $agent->id,
            'candidate_id' => $candidate->id,
            'app_id' => $app->id,
            'to_stage_id' => $toStage->id,
            'to_stage_code' => $toStage->code,
            'bank_id' => Account::query()->where('code', AccountCatalog::CODE_BANK)->firstOrFail()->id,
        ];
    });

    Sanctum::actingAs($admin);

    // Create fixed, percent, and per_stage rules
    $fixedRuleId = postJson("{$host}/api/v1/finance/commission-rules", [
        'name' => 'Fixed Sourcing Bonus',
        'sub_agent_id' => $fixture['agent_id'],
        'calculation_type' => 'fixed',
        'fixed_amount' => '10000.0000',
        'currency' => 'BDT',
    ])->assertCreated()->json('data.id');

    $percentRuleId = postJson("{$host}/api/v1/finance/commission-rules", [
        'name' => 'Percent Package Fee',
        'calculation_type' => 'percent',
        'percent_rate' => '10.0000',
        'currency' => 'BDT',
    ])->assertCreated()->json('data.id');

    postJson("{$host}/api/v1/finance/commission-rules", [
        'name' => 'Stage Auto Bonus',
        'sub_agent_id' => $fixture['agent_id'],
        'calculation_type' => 'per_stage',
        'fixed_amount' => '5000.0000',
        'currency' => 'BDT',
        'trigger_stage_code' => $fixture['to_stage_code'],
    ])->assertCreated();

    // Auto per-stage accrual via TransitionApplicationStage
    app(TenantContext::class)->runAs($tenant, function () use ($fixture, $admin): void {
        $app = Application::query()->findOrFail($fixture['app_id']);
        app(TransitionApplicationStage::class)->execute($app, $fixture['to_stage_id'], 'Stage move', $admin);
    });

    $stageComms = getJson("{$host}/api/v1/finance/commissions")->assertOk()->json('data');
    expect($stageComms)->toHaveCount(1)
        ->and($stageComms[0]['amount'])->toBe('5000.0000');
    $stageCommId = $stageComms[0]['id'];

    // Manual fixed + percent commissions
    $fixedCommId = postJson("{$host}/api/v1/finance/commissions", [
        'sub_agent_id' => $fixture['agent_id'],
        'candidate_id' => $fixture['candidate_id'],
        'commission_rule_id' => $fixedRuleId,
        'entry_date' => '2026-12-05',
    ])->assertCreated()->assertJsonPath('data.amount', '10000.0000')->json('data.id');

    $percentCommId = postJson("{$host}/api/v1/finance/commissions", [
        'sub_agent_id' => $fixture['agent_id'],
        'candidate_id' => $fixture['candidate_id'],
        'commission_rule_id' => $percentRuleId,
        'entry_date' => '2026-12-05',
        'base_amount' => '150000.0000',
    ])->assertCreated()->assertJsonPath('data.amount', '15000.0000')->json('data.id');

    // Reverse the percent commission
    postJson("{$host}/api/v1/finance/commissions/{$percentCommId}/reverse", [
        'entry_date' => '2026-12-06',
        'reason' => 'Duplicate agreement',
    ])->assertOk()->assertJsonPath('data.status', Commission::STATUS_REVERSED);

    // Store USD -> BDT = 120.00000000 (tests automatic inverse BDT -> USD lookup!)
    postJson("{$host}/api/v1/finance/exchange-rates", [
        'base_currency' => 'USD',
        'quote_currency' => 'BDT',
        'rate' => '120.00000000',
        'effective_date' => '2026-12-01',
    ])->assertCreated();

    // Batch payout of stage (5000) + fixed (10000) = BDT 15000 settled in USD (~125.0000)
    postJson("{$host}/api/v1/finance/payouts", [
        'sub_agent_id' => $fixture['agent_id'],
        'payout_date' => '2026-12-10',
        'payout_account_id' => $fixture['bank_id'],
        'payment_method' => 'bank',
        'paid_currency' => 'USD',
        'items' => [
            ['commission_id' => $stageCommId, 'amount' => '5000.0000'],
            ['commission_id' => $fixedCommId, 'amount' => '10000.0000'],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.total_amount', '15000.0000')
        ->assertJsonPath('data.paid_currency', 'USD');

    // Paid commission cannot be reversed
    postJson("{$host}/api/v1/finance/commissions/{$fixedCommId}/reverse", [
        'entry_date' => '2026-12-11',
        'reason' => 'Should fail',
    ])->assertUnprocessable();

    $tb = app(TenantContext::class)->runAs($tenant, fn (): array => app(GetTrialBalance::class)->execute());
    foreach ($tb['totals_by_currency'] as $tot) {
        expect($tot['is_balanced'])->toBeTrue();
    }
});

it('blocks ledger-writing receivables and commission actions inside a locked fiscal period', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'rcv-locked']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $admin = makeRcvUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = rcvHost($tenant->slug);

    $fixture = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin): array {
        FiscalPeriod::query()->create([
            'tenant_id' => $tenant->id,
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'status' => FiscalPeriod::STATUS_LOCKED,
            'locked_by' => $admin->id,
            'locked_at' => now(),
        ]);

        return [
            'candidate_id' => Candidate::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $admin->id])->id,
            'agent_id' => SubAgent::factory()->create(['tenant_id' => $tenant->id])->id,
        ];
    });

    Sanctum::actingAs($admin);

    postJson("{$host}/api/v1/finance/receivables", [
        'candidate_id' => $fixture['candidate_id'],
        'issue_date' => '2026-10-15',
        'currency' => 'BDT',
        'total_amount' => '10000.0000',
        'installments' => [['label' => 'Full', 'due_date' => '2026-10-20', 'amount' => '10000.0000']],
    ])->assertUnprocessable();

    postJson("{$host}/api/v1/finance/commissions", [
        'sub_agent_id' => $fixture['agent_id'],
        'candidate_id' => $fixture['candidate_id'],
        'entry_date' => '2026-10-15',
        'amount' => '2000.0000',
        'currency' => 'BDT',
    ])->assertUnprocessable();
});

it('enforces RBAC across all five roles on receivables and commissions endpoints', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'rcv-rbac']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenant);
    $host = rcvHost($tenant->slug);

    $admin = makeRcvUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $accountant = makeRcvUser($tenant, RoleCatalog::ACCOUNTANT);
    $recruiter = makeRcvUser($tenant, RoleCatalog::RECRUITER);
    $processor = makeRcvUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $agent = makeRcvUser($tenant, RoleCatalog::FIELD_AGENT);

    foreach ([$admin, $accountant] as $allowed) {
        Sanctum::actingAs($allowed);
        getJson("{$host}/api/v1/finance/exchange-rates")->assertOk();
        getJson("{$host}/api/v1/finance/receivables")->assertOk();
        getJson("{$host}/api/v1/finance/refunds")->assertOk();
        getJson("{$host}/api/v1/finance/commission-rules")->assertOk();
        getJson("{$host}/api/v1/finance/commissions")->assertOk();
        getJson("{$host}/api/v1/finance/payouts")->assertOk();
    }

    foreach ([$recruiter, $processor, $agent] as $denied) {
        Sanctum::actingAs($denied);
        getJson("{$host}/api/v1/finance/exchange-rates")->assertForbidden();
        postJson("{$host}/api/v1/finance/exchange-rates", [])->assertForbidden();
        getJson("{$host}/api/v1/finance/receivables")->assertForbidden();
        postJson("{$host}/api/v1/finance/receivables", [])->assertForbidden();
        getJson("{$host}/api/v1/finance/refunds")->assertForbidden();
        getJson("{$host}/api/v1/finance/commission-rules")->assertForbidden();
        getJson("{$host}/api/v1/finance/commissions")->assertForbidden();
        getJson("{$host}/api/v1/finance/payouts")->assertForbidden();
    }
});

it('isolates all nine receivables and commissions tables across tenants via HTTP and raw SQL', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'rcv-iso-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'rcv-iso-b']);
    app(SeedDefaultChartOfAccounts::class)->execute($tenantA);
    app(SeedDefaultChartOfAccounts::class)->execute($tenantB);

    $adminA = makeRcvUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeRcvUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $bData = app(TenantContext::class)->runAs($tenantB, function () use ($tenantB, $adminB): array {
        $cand = Candidate::factory()->create(['tenant_id' => $tenantB->id, 'created_by' => $adminB->id]);
        $agent = SubAgent::factory()->create(['tenant_id' => $tenantB->id]);
        $bank = Account::query()->where('code', AccountCatalog::CODE_BANK)->firstOrFail();

        return [
            'candidate_id' => $cand->id,
            'agent_id' => $agent->id,
            'bank_id' => $bank->id,
        ];
    });

    Sanctum::actingAs($adminB);
    $hostB = rcvHost($tenantB->slug);
    postJson("{$hostB}/api/v1/finance/exchange-rates", [
        'base_currency' => 'EUR',
        'quote_currency' => 'BDT',
        'rate' => '130.00000000',
        'effective_date' => '2026-12-01',
    ])->assertCreated();
    $recvId = postJson("{$hostB}/api/v1/finance/receivables", [
        'candidate_id' => $bData['candidate_id'],
        'issue_date' => '2026-12-01',
        'currency' => 'BDT',
        'total_amount' => '50000.0000',
        'installments' => [['label' => 'Full', 'due_date' => '2026-12-10', 'amount' => '50000.0000']],
    ])->assertCreated()->json('data.id');
    postJson("{$hostB}/api/v1/finance/receivables/{$recvId}/receipts", [
        'receipt_date' => '2026-12-02',
        'paid_amount' => '50000.0000',
        'paid_currency' => 'BDT',
        'payment_method' => 'bank',
        'deposit_account_id' => $bData['bank_id'],
    ])->assertCreated();
    $refundId = postJson("{$hostB}/api/v1/finance/refunds", [
        'candidate_receivable_id' => $recvId,
        'refund_date' => '2026-12-03',
        'amount' => '10000.0000',
        'reason_type' => 'visa_failed',
        'reason' => 'Tenant B refund',
        'payout_account_id' => $bData['bank_id'],
    ])->assertCreated()->json('data.id');
    $ruleId = postJson("{$hostB}/api/v1/finance/commission-rules", [
        'name' => 'Tenant B Rule',
        'calculation_type' => 'fixed',
        'fixed_amount' => '4000.0000',
        'currency' => 'BDT',
    ])->assertCreated()->json('data.id');
    $commId = postJson("{$hostB}/api/v1/finance/commissions", [
        'sub_agent_id' => $bData['agent_id'],
        'candidate_id' => $bData['candidate_id'],
        'commission_rule_id' => $ruleId,
        'entry_date' => '2026-12-03',
    ])->assertCreated()->json('data.id');
    postJson("{$hostB}/api/v1/finance/payouts", [
        'sub_agent_id' => $bData['agent_id'],
        'payout_date' => '2026-12-04',
        'payout_account_id' => $bData['bank_id'],
        'payment_method' => 'bank',
        'items' => [['commission_id' => $commId, 'amount' => '4000.0000']],
    ])->assertCreated();

    // HTTP isolation under Tenant A
    Sanctum::actingAs($adminA);
    $hostA = rcvHost($tenantA->slug);
    getJson("{$hostA}/api/v1/finance/receivables/{$recvId}")->assertNotFound();
    postJson("{$hostA}/api/v1/finance/refunds/{$refundId}/approve")->assertNotFound();
    postJson("{$hostA}/api/v1/finance/commissions/{$commId}/reverse", [
        'entry_date' => '2026-12-05',
        'reason' => 'Hijack',
    ])->assertNotFound();

    // Raw SQL RLS isolation (unset context -> 0 rows on all 9 tables)
    $tables = [
        'exchange_rates',
        'candidate_receivables',
        'payment_schedule_items',
        'candidate_receipts',
        'candidate_refunds',
        'commission_rules',
        'commissions',
        'commission_payouts',
        'commission_payout_items',
    ];

    app(TenantContext::class)->clear();
    foreach ($tables as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }

    app(TenantContext::class)->runAs($tenantA, function () use ($tables): void {
        foreach ($tables as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
    });
})->group('tenant-leakage');
