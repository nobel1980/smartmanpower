<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Domain\Recruitment\Models\Application;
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

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function pipeHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makePipeUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

it('seeds editable Bangladesh pipeline, enforces editing guards, and validates transition rules end-to-end', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'pipe-flow']);
    $admin = makePipeUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $recruiter = makePipeUser($tenant, RoleCatalog::RECRUITER);
    $officer = makePipeUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $host = pipeHost($tenant->slug);

    $pipeline = app(SeedDefaultPipeline::class)->execute($tenant);
    expect($pipeline->stages)->toHaveCount(10)
        ->and($pipeline->transitions->count())->toBeGreaterThanOrEqual(14);

    /** @var array<string, string> $stageIdByCode */
    $stageIdByCode = $pipeline->stages->pluck('id', 'code')->all();

    $fixture = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin): array {
        $emp = Employer::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $admin->id]);
        $demand = Demand::factory()->create(['tenant_id' => $tenant->id, 'employer_id' => $emp->id, 'created_by' => $admin->id]);
        $pos = DemandPosition::factory()->create(['tenant_id' => $tenant->id, 'demand_id' => $demand->id, 'quantity' => 5, 'filled_quantity' => 0]);
        $cand = Candidate::factory()->create([
            'tenant_id' => $tenant->id,
            'passport_no_encrypted' => null,
            'passport_expiry_date' => null,
            'created_by' => $admin->id,
        ]);

        return ['demand' => $demand, 'position' => $pos, 'candidate' => $cand];
    });

    Sanctum::actingAs($recruiter);

    // Create application -> starts at first stage (applied) with initial history row.
    $createRes = postJson("{$host}/api/v1/applications", [
        'candidate_id' => $fixture['candidate']->id,
        'demand_id' => $fixture['demand']->id,
        'demand_position_id' => $fixture['position']->id,
        'notes' => 'Initial screening',
    ])->assertCreated();

    $appId = (string) $createRes->json('data.id');
    expect($createRes->json('data.current_stage.code'))->toBe('applied')
        ->and($createRes->json('data.stage_history'))->toHaveCount(1);

    // Duplicate active application rejected.
    postJson("{$host}/api/v1/applications", [
        'candidate_id' => $fixture['candidate']->id,
        'demand_id' => $fixture['demand']->id,
        'demand_position_id' => $fixture['position']->id,
    ])->assertUnprocessable();

    // Disallowed jump (applied -> medical) rejected.
    postJson("{$host}/api/v1/applications/{$appId}/transition", [
        'to_stage_id' => $stageIdByCode['medical'],
    ])->assertUnprocessable();

    // Rejection requires a note.
    postJson("{$host}/api/v1/applications/{$appId}/transition", [
        'to_stage_id' => $stageIdByCode['rejected'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['note']);

    // Advance applied -> shortlisted -> interview -> selected (auto-task created!).
    postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['shortlisted']])->assertOk();
    postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['interview']])->assertOk();
    $selectedRes = postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['selected']])->assertOk();

    /** @var list<array<string, mixed>> $tasks */
    $tasks = $selectedRes->json('data.tasks');
    expect($tasks)->toHaveCount(1);
    $taskId = (string) $tasks[0]['id'];

    // Toggle auto-task complete.
    patchJson("{$host}/api/v1/applications/{$appId}/tasks/{$taskId}", [
        'status' => ApplicationTask::STATUS_COMPLETED,
    ])->assertOk()->assertJsonPath('data.status', ApplicationTask::STATUS_COMPLETED);

    // selected -> medical fails when candidate lacks passport fields + passport document.
    postJson("{$host}/api/v1/applications/{$appId}/transition", [
        'to_stage_id' => $stageIdByCode['medical'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['required_fields', 'required_documents']);

    // Attach passport fields + clean passport doc -> selected -> medical succeeds.
    app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $fixture): void {
        $fixture['candidate']->update([
            'passport_no_encrypted' => 'A11223344',
            'passport_expiry_date' => now()->addYears(4)->toDateString(),
        ]);
        $file = StoredFile::factory()->create(['tenant_id' => $tenant->id, 'uploaded_by' => $admin->id]);
        CandidateDocument::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $fixture['candidate']->id,
            'file_id' => $file->id,
            'document_type' => DocumentTypeCatalog::PASSPORT,
            'created_by' => $admin->id,
        ]);
    });

    postJson("{$host}/api/v1/applications/{$appId}/transition", [
        'to_stage_id' => $stageIdByCode['medical'],
    ])->assertOk()->assertJsonPath('data.current_stage.code', 'medical');

    // Recruiter is forbidden from medical -> visa_processing (Processing Officer / Admin only).
    postJson("{$host}/api/v1/applications/{$appId}/transition", [
        'to_stage_id' => $stageIdByCode['visa_processing'],
    ])->assertForbidden();

    // Processing Officer fails medical -> visa_processing until GAMCA medical doc is verified.
    Sanctum::actingAs($officer);
    $medicalDoc = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $fixture): CandidateDocument {
        $file = StoredFile::factory()->create(['tenant_id' => $tenant->id, 'uploaded_by' => $admin->id]);

        return CandidateDocument::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $fixture['candidate']->id,
            'file_id' => $file->id,
            'document_type' => DocumentTypeCatalog::GAMCA_MEDICAL,
            'verification_status' => CandidateDocument::STATUS_PENDING,
            'created_by' => $admin->id,
        ]);
    });

    postJson("{$host}/api/v1/applications/{$appId}/transition", [
        'to_stage_id' => $stageIdByCode['visa_processing'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['required_documents']);

    // Verify GAMCA medical + add visa, BMET card, and flight ticket -> progress to deployed!
    app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $fixture, $medicalDoc): void {
        $medicalDoc->update(['verification_status' => CandidateDocument::STATUS_VERIFIED, 'verified_by' => $admin->id, 'verified_at' => now()]);
        foreach ([DocumentTypeCatalog::VISA, DocumentTypeCatalog::BMET_CARD, DocumentTypeCatalog::FLIGHT_TICKET] as $type) {
            $file = StoredFile::factory()->create(['tenant_id' => $tenant->id, 'uploaded_by' => $admin->id]);
            CandidateDocument::factory()->create([
                'tenant_id' => $tenant->id,
                'candidate_id' => $fixture['candidate']->id,
                'file_id' => $file->id,
                'document_type' => $type,
                'verification_status' => CandidateDocument::STATUS_VERIFIED,
                'created_by' => $admin->id,
            ]);
        }
    });

    postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['visa_processing']])->assertOk();
    postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['bmet_clearance']])->assertOk();
    postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['ticketed']])->assertOk();
    postJson("{$host}/api/v1/applications/{$appId}/transition", ['to_stage_id' => $stageIdByCode['deployed']])
        ->assertOk()
        ->assertJsonPath('data.current_stage.code', 'deployed')
        ->assertJsonPath('data.position.filled_quantity', 1);

    // Agency Admin cannot remove an occupied stage (422), but can rename and add custom stages.
    Sanctum::actingAs($admin);
    putJson("{$host}/api/v1/pipelines/{$pipeline->id}", [
        'name' => 'Custom Pipeline',
        'stages' => [
            ['id' => $stageIdByCode['applied'], 'name' => 'Intake', 'code' => 'applied'],
            ['name' => 'Custom Check', 'code' => 'custom_check'],
        ],
    ])->assertUnprocessable();

    $stagesPayload = $pipeline->stages->map(fn ($s): array => [
        'id' => $s->id,
        'name' => $s->code === 'applied' ? 'New Intake' : $s->name,
        'code' => $s->code,
        'is_terminal' => $s->is_terminal,
        'is_rejection' => $s->is_rejection,
        'color' => $s->color,
    ])->values()->all();
    $stagesPayload[] = ['name' => 'Orientation', 'code' => 'orientation', 'is_terminal' => false, 'is_rejection' => false, 'color' => 'blue'];

    putJson("{$host}/api/v1/pipelines/{$pipeline->id}", [
        'name' => 'Bangladesh GCC Pipeline',
        'is_default' => true,
        'stages' => $stagesPayload,
    ])->assertOk()
        ->assertJsonPath('data.name', 'Bangladesh GCC Pipeline')
        ->assertJsonCount(11, 'data.stages');
});

it('enforces pipeline RBAC across agency roles', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'pipe-rbac']);
    $host = pipeHost($tenant->slug);

    $admin = makePipeUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $recruiter = makePipeUser($tenant, RoleCatalog::RECRUITER);
    $accountant = makePipeUser($tenant, RoleCatalog::ACCOUNTANT);
    $fieldAgent = makePipeUser($tenant, RoleCatalog::FIELD_AGENT);

    $pipeline = app(SeedDefaultPipeline::class)->execute($tenant);

    // Accountant & Field Agent cannot view or configure pipelines/applications.
    foreach ([$accountant, $fieldAgent] as $blocked) {
        Sanctum::actingAs($blocked);
        getJson("{$host}/api/v1/pipelines")->assertForbidden();
        getJson("{$host}/api/v1/applications")->assertForbidden();
    }

    // Recruiter can view pipelines/applications but cannot configure pipelines.
    Sanctum::actingAs($recruiter);
    getJson("{$host}/api/v1/pipelines")->assertOk();
    putJson("{$host}/api/v1/pipelines/{$pipeline->id}", [
        'name' => 'Nope',
        'stages' => [
            ['name' => 'A', 'code' => 'a'],
            ['name' => 'B', 'code' => 'b'],
        ],
    ])->assertForbidden();

    // Admin can view and configure.
    Sanctum::actingAs($admin);
    getJson("{$host}/api/v1/pipelines")->assertOk();
});

it('isolates stage_transitions, applications, history, and tasks across tenants', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'pipe-alpha']);
    $tenantB = Tenant::factory()->create(['slug' => 'pipe-beta']);

    $adminA = makePipeUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makePipeUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $pipelineA = app(SeedDefaultPipeline::class)->execute($tenantA);
    app(SeedDefaultPipeline::class)->execute($tenantB);

    $appA = app(TenantContext::class)->runAs($tenantA, function () use ($tenantA, $adminA, $pipelineA): Application {
        $app = Application::factory()->create([
            'tenant_id' => $tenantA->id,
            'pipeline_definition_id' => $pipelineA->id,
            'current_stage_id' => $pipelineA->stages->firstOrFail()->id,
            'created_by' => $adminA->id,
        ]);
        $app->tasks()->create([
            'tenant_id' => $tenantA->id,
            'stage_id' => $pipelineA->stages->firstOrFail()->id,
            'title' => 'Alpha Secret Task',
            'status' => ApplicationTask::STATUS_OPEN,
            'created_by' => $adminA->id,
        ]);

        return $app;
    });

    Sanctum::actingAs($adminB);
    $hostB = pipeHost($tenantB->slug);

    getJson("{$hostB}/api/v1/pipelines/{$pipelineA->id}")->assertNotFound();
    getJson("{$hostB}/api/v1/applications")->assertOk()->assertJsonCount(0, 'data');
    getJson("{$hostB}/api/v1/applications/{$appA->id}")->assertNotFound();
    postJson("{$hostB}/api/v1/applications/{$appA->id}/transition", [
        'to_stage_id' => $pipelineA->stages->last()?->id,
    ])->assertNotFound();
    deleteJson("{$hostB}/api/v1/applications/{$appA->id}")->assertNotFound();

    $countsInB = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        /** @var object{c: int|string} $appsRow */
        $appsRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM applications');
        /** @var object{c: int|string} $tasksRow */
        $tasksRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM application_tasks');
        /** @var object{c: int|string} $historyRow */
        $historyRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM application_stage_history');

        return [
            'apps' => (int) $appsRow->c,
            'tasks' => (int) $tasksRow->c,
            'history' => (int) $historyRow->c,
            'foreign_trans_visible' => count(
                DB::connection('pgsql')->select('SELECT id FROM stage_transitions WHERE tenant_id != ?', [$tenantB->id])
            ),
        ];
    });

    expect($countsInB['apps'])->toBe(0)
        ->and($countsInB['tasks'])->toBe(0)
        ->and($countsInB['history'])->toBe(0)
        ->and($countsInB['foreign_trans_visible'])->toBe(0);
})->group('tenant-leakage');
