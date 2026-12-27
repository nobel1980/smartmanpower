<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationStageHistory;
use App\Domain\Recruitment\Models\ApplicationTask;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

function repHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeRepUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

it('returns accurate metrics across all four v1 reports and enforces RBAC', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'rep-alpha']);
    $admin = makeRepUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $recruiter = makeRepUser($tenant, RoleCatalog::RECRUITER);
    $accountant = makeRepUser($tenant, RoleCatalog::ACCOUNTANT);
    $fieldAgent = makeRepUser($tenant, RoleCatalog::FIELD_AGENT);
    $host = repHost($tenant->slug);

    $pipeline = app(SeedDefaultPipeline::class)->execute($tenant);
    /** @var array<string, string> $stages */
    $stages = $pipeline->stages->pluck('id', 'code')->all();

    app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $recruiter, $pipeline, $stages): void {
        $emp = Employer::factory()->create(['tenant_id' => $tenant->id, 'company_name' => 'Alpha Corp', 'created_by' => $admin->id]);
        $demand = Demand::factory()->create([
            'tenant_id' => $tenant->id,
            'employer_id' => $emp->id,
            'title' => 'Alpha Drive',
            'status' => Demand::STATUS_OPEN,
            'created_by' => $admin->id,
        ]);
        $pos = DemandPosition::factory()->create([
            'tenant_id' => $tenant->id,
            'demand_id' => $demand->id,
            'quantity' => 10,
            'filled_quantity' => 2,
        ]);

        $cand1 = Candidate::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $recruiter->id]);
        $cand2 = Candidate::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $recruiter->id]);

        // Documents: 1 expired passport, 1 5-day GAMCA medical, 1 valid CV.
        foreach ([
            [DocumentTypeCatalog::PASSPORT, now()->subDays(3)->toDateString()],
            [DocumentTypeCatalog::GAMCA_MEDICAL, now()->addDays(5)->toDateString()],
            [DocumentTypeCatalog::CV, now()->addDays(120)->toDateString()],
        ] as [$docType, $expiry]) {
            $file = StoredFile::factory()->create(['tenant_id' => $tenant->id, 'uploaded_by' => $admin->id]);
            CandidateDocument::factory()->create([
                'tenant_id' => $tenant->id,
                'candidate_id' => $cand1->id,
                'file_id' => $file->id,
                'document_type' => $docType,
                'expires_at' => $expiry,
                'created_by' => $admin->id,
            ]);
        }

        // Deployed application + stage history + tasks.
        $app1 = Application::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $cand1->id,
            'demand_id' => $demand->id,
            'demand_position_id' => $pos->id,
            'pipeline_definition_id' => $pipeline->id,
            'current_stage_id' => $stages['deployed'],
            'created_by' => $recruiter->id,
        ]);
        ApplicationStageHistory::query()->create([
            'tenant_id' => $tenant->id,
            'application_id' => $app1->id,
            'from_stage_id' => null,
            'to_stage_id' => $stages['applied'],
            'moved_by' => $recruiter->id,
            'moved_at' => now()->subDays(5),
        ]);
        ApplicationStageHistory::query()->create([
            'tenant_id' => $tenant->id,
            'application_id' => $app1->id,
            'from_stage_id' => $stages['applied'],
            'to_stage_id' => $stages['deployed'],
            'moved_by' => $recruiter->id,
            'moved_at' => now(),
        ]);

        // Active application in applied stage.
        $app2 = Application::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $cand2->id,
            'demand_id' => $demand->id,
            'demand_position_id' => $pos->id,
            'pipeline_definition_id' => $pipeline->id,
            'current_stage_id' => $stages['applied'],
            'created_by' => $recruiter->id,
        ]);
        ApplicationStageHistory::query()->create([
            'tenant_id' => $tenant->id,
            'application_id' => $app2->id,
            'from_stage_id' => null,
            'to_stage_id' => $stages['applied'],
            'moved_by' => $recruiter->id,
            'moved_at' => now(),
        ]);

        ApplicationTask::query()->create([
            'tenant_id' => $tenant->id,
            'application_id' => $app1->id,
            'title' => 'Done Task',
            'status' => ApplicationTask::STATUS_COMPLETED,
            'created_by' => $recruiter->id,
        ]);
        ApplicationTask::query()->create([
            'tenant_id' => $tenant->id,
            'application_id' => $app2->id,
            'title' => 'Open Task',
            'status' => ApplicationTask::STATUS_OPEN,
            'created_by' => $recruiter->id,
        ]);
    });

    Sanctum::actingAs($admin);

    // 1. Pipeline funnel report.
    $funnel = getJson("{$host}/api/v1/reports/pipeline-funnel")->assertOk();
    /** @var list<array<string, mixed>> $funnelStages */
    $funnelStages = $funnel->json('data.stages');
    $appliedRow = collect($funnelStages)->firstWhere('stage_code', 'applied');
    $deployedRow = collect($funnelStages)->firstWhere('stage_code', 'deployed');
    expect($appliedRow['active_applications_count'] ?? null)->toBe(1)
        ->and($appliedRow['total_entered_count'] ?? null)->toBe(2)
        ->and($deployedRow['active_applications_count'] ?? null)->toBe(1)
        ->and($deployedRow['conversion_rate_pct'] ?? null)->toBe('50.00');

    // 2. Demand fill rate report.
    getJson("{$host}/api/v1/reports/demand-fill-rate")
        ->assertOk()
        ->assertJsonPath('data.summary.demands_count', 1)
        ->assertJsonPath('data.summary.total_quantity', 10)
        ->assertJsonPath('data.summary.filled_quantity', 2)
        ->assertJsonPath('data.summary.overall_fill_rate_pct', '20.00')
        ->assertJsonPath('data.summary.active_applications_count', 2);

    // 3. Document expiry report (Admin sees summary + all 3 detail rows).
    getJson("{$host}/api/v1/reports/document-expiry")
        ->assertOk()
        ->assertJsonPath('data.summary.expired', 1)
        ->assertJsonPath('data.summary.expiring_7_days', 1)
        ->assertJsonPath('data.summary.valid', 1)
        ->assertJsonPath('data.summary.total', 3)
        ->assertJsonCount(3, 'data.items');

    // 4. Recruiter performance report.
    $perf = getJson("{$host}/api/v1/reports/recruiter-performance")->assertOk();
    /** @var list<array<string, mixed>> $perfItems */
    $perfItems = $perf->json('data.items');
    $recruiterRow = collect($perfItems)->firstWhere('user_id', $recruiter->id);
    expect($recruiterRow['candidates_added'] ?? null)->toBe(2)
        ->and($recruiterRow['applications_created'] ?? null)->toBe(2)
        ->and($recruiterRow['transitions_performed'] ?? null)->toBe(1)
        ->and($recruiterRow['deployments_count'] ?? null)->toBe(1)
        ->and($recruiterRow['open_tasks_count'] ?? null)->toBe(1)
        ->and($recruiterRow['completed_tasks_count'] ?? null)->toBe(1);

    // Accountant gets 200 on reports, aggregate summary only for document expiry (no candidate detail rows).
    Sanctum::actingAs($accountant);
    getJson("{$host}/api/v1/reports/demand-fill-rate")->assertOk();
    getJson("{$host}/api/v1/reports/document-expiry")
        ->assertOk()
        ->assertJsonPath('data.summary.total', 3)
        ->assertJsonCount(0, 'data.items');

    // Field Agent has no reports.view permission.
    Sanctum::actingAs($fieldAgent);
    getJson("{$host}/api/v1/reports/pipeline-funnel")->assertForbidden();
    getJson("{$host}/api/v1/reports/demand-fill-rate")->assertForbidden();
    getJson("{$host}/api/v1/reports/document-expiry")->assertForbidden();
    getJson("{$host}/api/v1/reports/recruiter-performance")->assertForbidden();
});

it('enforces strict RLS tenant isolation on all four security_invoker reporting views', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'rep-iso-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'rep-iso-b']);

    $adminA = makeRepUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeRepUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $pipelineA = app(SeedDefaultPipeline::class)->execute($tenantA);
    app(SeedDefaultPipeline::class)->execute($tenantB);

    app(TenantContext::class)->runAs($tenantA, function () use ($tenantA, $adminA, $pipelineA): void {
        $emp = Employer::factory()->create(['tenant_id' => $tenantA->id, 'created_by' => $adminA->id]);
        $demand = Demand::factory()->create(['tenant_id' => $tenantA->id, 'employer_id' => $emp->id, 'created_by' => $adminA->id]);
        $pos = DemandPosition::factory()->create(['tenant_id' => $tenantA->id, 'demand_id' => $demand->id]);
        $cand = Candidate::factory()->create(['tenant_id' => $tenantA->id, 'created_by' => $adminA->id]);
        $file = StoredFile::factory()->create(['tenant_id' => $tenantA->id, 'uploaded_by' => $adminA->id]);
        CandidateDocument::factory()->create([
            'tenant_id' => $tenantA->id,
            'candidate_id' => $cand->id,
            'file_id' => $file->id,
            'expires_at' => now()->subDay()->toDateString(),
            'created_by' => $adminA->id,
        ]);
        Application::factory()->create([
            'tenant_id' => $tenantA->id,
            'candidate_id' => $cand->id,
            'demand_id' => $demand->id,
            'demand_position_id' => $pos->id,
            'pipeline_definition_id' => $pipelineA->id,
            'current_stage_id' => $pipelineA->stages->firstOrFail()->id,
            'created_by' => $adminA->id,
        ]);
    });

    // HTTP checks from Tenant B return zero Tenant A data.
    Sanctum::actingAs($adminB);
    $hostB = repHost($tenantB->slug);

    getJson("{$hostB}/api/v1/reports/demand-fill-rate")->assertOk()->assertJsonPath('data.summary.demands_count', 0);
    getJson("{$hostB}/api/v1/reports/document-expiry")->assertOk()->assertJsonPath('data.summary.total', 0);
    getJson("{$hostB}/api/v1/reports/recruiter-performance")
        ->assertOk()
        ->assertJsonPath('data.totals.candidates_added', 0)
        ->assertJsonCount(1, 'data.items');

    // Raw SQL checks under app_runtime (NOBYPASSRLS) in Tenant B context.
    $views = [
        'v_report_pipeline_funnel',
        'v_report_demand_fill_rate',
        'v_report_document_expiry',
        'v_report_recruiter_performance',
    ];

    DB::connection('pgsql')->transaction(function () use ($tenantA, $tenantB, $views): void {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        foreach ($views as $view) {
            $foreign = DB::connection('pgsql')->select("SELECT tenant_id FROM {$view} WHERE tenant_id = ?", [$tenantA->id]);
            expect($foreign)->toBeEmpty();
        }
    });

    // Fail-closed check: when app.current_tenant is unset, ALL 4 views return 0 rows.
    DB::connection('pgsql')->transaction(function () use ($views): void {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', '', true)");

        foreach ($views as $view) {
            /** @var object{c: int|string} $row */
            $row = DB::connection('pgsql')->selectOne("SELECT count(*) AS c FROM {$view}");
            expect((int) $row->c)->toBe(0);
        }
    });
})->group('tenant-leakage');
