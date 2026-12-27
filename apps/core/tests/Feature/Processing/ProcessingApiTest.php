<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Processing\Actions\SeedDefaultProcessingRules;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Models\ProcessingTransitionRule;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function procHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeProcUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

function makeProcPng(): string
{
    $image = imagecreatetruecolor(320, 200);
    $bg = (int) imagecolorallocate($image, 240, 245, 250);
    imagefill($image, 0, 0, $bg);
    $ink = (int) imagecolorallocate($image, 20, 50, 90);
    imagestring($image, 4, 20, 24, 'GAMCA MEDICAL SLIP', $ink);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

it('manages processing tasks with encrypted fields, signed attachments, and pipeline auto-transitions', function (): void {
    Storage::fake('s3');

    $tenant = Tenant::factory()->create(['slug' => 'proc-flow']);
    $admin = makeProcUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $officer = makeProcUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $host = procHost($tenant->slug);

    $pipeline = app(SeedDefaultPipeline::class)->execute($tenant);
    app(SeedDefaultProcessingRules::class)->execute($tenant);
    /** @var array<string, string> $stages */
    $stages = $pipeline->stages->pluck('id', 'code')->all();

    $fixture = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $pipeline, $stages): array {
        $emp = Employer::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $admin->id]);
        $demand = Demand::factory()->create(['tenant_id' => $tenant->id, 'employer_id' => $emp->id, 'created_by' => $admin->id]);
        $pos = DemandPosition::factory()->create(['tenant_id' => $tenant->id, 'demand_id' => $demand->id]);
        $cand = Candidate::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $admin->id]);
        $app = Application::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $cand->id,
            'demand_id' => $demand->id,
            'demand_position_id' => $pos->id,
            'pipeline_definition_id' => $pipeline->id,
            'current_stage_id' => $stages['medical'],
            'created_by' => $admin->id,
        ]);

        return ['candidate' => $cand, 'application' => $app];
    });

    Sanctum::actingAs($officer);

    // 1. Create GAMCA medical task with encrypted reference no & medical result.
    $createRes = postJson("{$host}/api/v1/processing/tasks", [
        'application_id' => $fixture['application']->id,
        'task_type' => ProcessingTaskCatalog::TYPE_GAMCA_MEDICAL,
        'status' => ProcessingTaskCatalog::STATUS_SUBMITTED,
        'reference_no' => 'GMC-998877',
        'medical_result' => 'FIT - Blood screening normal',
        'metadata' => ['center' => 'Dhaka Wafid Center'],
    ])->assertCreated();

    $taskId = (string) $createRes->json('data.id');
    expect($createRes->json('data.reference_no'))->toBe('GMC-998877')
        ->and($createRes->json('data.reference_no_last4'))->toBe('8877')
        ->and($createRes->json('data.medical_result'))->toBe('FIT - Blood screening normal');

    // Verify ciphertext in raw DB.
    /** @var object{reference_no_encrypted: string|null, medical_result_encrypted: string|null}|null $raw */
    $raw = DB::connection('pgsql')->transaction(function () use ($tenant, $taskId): ?object {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);

        return DB::connection('pgsql')->selectOne(
            'SELECT reference_no_encrypted, medical_result_encrypted FROM processing_tasks WHERE id = ?',
            [$taskId]
        );
    });
    expect($raw?->reference_no_encrypted)->not->toBe('GMC-998877')
        ->and($raw?->medical_result_encrypted)->not->toBe('FIT - Blood screening normal');

    // List endpoint masks reference_no and omits medical_result.
    $listRes = getJson("{$host}/api/v1/processing/tasks")->assertOk()->assertJsonCount(1, 'data');
    expect($listRes->json('data.0'))->not->toHaveKeys(['reference_no', 'medical_result']);

    // Detail endpoint returns decrypted fields and writes viewed audit log with redaction.
    getJson("{$host}/api/v1/processing/tasks/{$taskId}")
        ->assertOk()
        ->assertJsonPath('data.medical_result', 'FIT - Blood screening normal');

    $logs = app(TenantContext::class)->runAs($tenant, fn () => AuditLog::query()->where('auditable_id', $taskId)->get());
    expect($logs->pluck('event')->all())->toContain('created', 'viewed');
    expect(json_encode($logs->toArray()))->not->toContain('GMC-998877');
    expect(json_encode($logs->toArray()))->not->toContain('Blood screening normal');

    // 2. Updating to passed WITHOUT verified GAMCA document skips auto-transition cleanly (200).
    $skipRes = putJson("{$host}/api/v1/processing/tasks/{$taskId}", [
        'status' => ProcessingTaskCatalog::STATUS_PASSED,
    ])->assertOk();
    expect($skipRes->json('auto_transition.fired'))->toBeFalse()
        ->and($skipRes->json('auto_transition.reason'))->toBeString();

    // 3. Attach verified GAMCA medical document and re-save -> auto-transition fires medical -> visa_processing!
    app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin, $fixture): void {
        $file = StoredFile::factory()->create(['tenant_id' => $tenant->id, 'uploaded_by' => $admin->id]);
        CandidateDocument::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $fixture['candidate']->id,
            'file_id' => $file->id,
            'document_type' => DocumentTypeCatalog::GAMCA_MEDICAL,
            'verification_status' => CandidateDocument::STATUS_VERIFIED,
            'created_by' => $admin->id,
        ]);
    });

    $fireRes = putJson("{$host}/api/v1/processing/tasks/{$taskId}", [
        'status' => ProcessingTaskCatalog::STATUS_PASSED,
    ])->assertOk();
    expect($fireRes->json('auto_transition.fired'))->toBeTrue()
        ->and($fireRes->json('auto_transition.to_stage_code'))->toBe('visa_processing')
        ->and($fireRes->json('data.application.current_stage.code'))->toBe('visa_processing');

    // 4. Signed S3 attachment upload -> clean scan -> watermarked download.
    $png = makeProcPng();
    $presign = postJson("{$host}/api/v1/processing/tasks/{$taskId}/attachments/presign", [
        'label' => 'GAMCA Fit Slip',
        'original_name' => 'gamca-slip.png',
        'mime_type' => 'image/png',
        'size_bytes' => strlen($png),
    ])->assertCreated();

    $attId = (string) $presign->json('data.id');
    $fileId = (string) $presign->json('data.file.id');
    Storage::disk('s3')->put("tenants/{$tenant->id}/processing/{$fileId}", $png);

    postJson("{$host}/api/v1/processing/tasks/{$taskId}/attachments/{$attId}/finalize")
        ->assertOk()
        ->assertJsonPath('data.file.scan_status', StoredFile::SCAN_CLEAN)
        ->assertJsonPath('data.can_download', true);

    $dl = get("{$host}/api/v1/processing/tasks/{$taskId}/attachments/{$attId}/download")
        ->assertOk()
        ->assertHeader('X-Watermark-Applied', 'true');
    expect($dl->getContent())->not->toBe($png);

    // 5. Quarantined attachment blocked with 423.
    $bad = 'EICAR-TEST-SIGNATURE';
    $presignBad = postJson("{$host}/api/v1/processing/tasks/{$taskId}/attachments/presign", [
        'original_name' => 'bad.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => strlen($bad),
    ])->assertCreated();
    $badAttId = (string) $presignBad->json('data.id');
    $badFileId = (string) $presignBad->json('data.file.id');
    Storage::disk('s3')->put("tenants/{$tenant->id}/processing/{$badFileId}", $bad);

    postJson("{$host}/api/v1/processing/tasks/{$taskId}/attachments/{$badAttId}/finalize")
        ->assertOk()
        ->assertJsonPath('data.file.scan_status', StoredFile::SCAN_INFECTED);

    get("{$host}/api/v1/processing/tasks/{$taskId}/attachments/{$badAttId}/download")->assertStatus(423);

    // 6. Configurable transition rules API.
    getJson("{$host}/api/v1/processing/transition-rules?pipeline_definition_id={$pipeline->id}")
        ->assertOk()
        ->assertJsonCount(4, 'data');

    putJson("{$host}/api/v1/processing/transition-rules", [
        'pipeline_definition_id' => $pipeline->id,
        'rules' => [
            [
                'task_type' => ProcessingTaskCatalog::TYPE_GAMCA_MEDICAL,
                'trigger_status' => ProcessingTaskCatalog::STATUS_PASSED,
                'target_stage_id' => $stages['visa_processing'],
                'is_active' => true,
            ],
        ],
    ])->assertOk()->assertJsonCount(1, 'data');
});

it('enforces processing RBAC across all agency roles', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'proc-rbac']);
    $host = procHost($tenant->slug);

    makeProcUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $officer = makeProcUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $recruiter = makeProcUser($tenant, RoleCatalog::RECRUITER);
    $accountant = makeProcUser($tenant, RoleCatalog::ACCOUNTANT);
    $fieldAgent = makeProcUser($tenant, RoleCatalog::FIELD_AGENT);

    Sanctum::actingAs($officer);
    getJson("{$host}/api/v1/processing/tasks")->assertOk();
    getJson("{$host}/api/v1/processing/transition-rules")->assertOk();

    foreach ([$recruiter, $accountant, $fieldAgent] as $blocked) {
        Sanctum::actingAs($blocked);
        getJson("{$host}/api/v1/processing/tasks")->assertForbidden();
        getJson("{$host}/api/v1/processing/transition-rules")->assertForbidden();
    }
});

it('isolates processing_tasks, attachments, and transition_rules across tenants', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'proc-alpha']);
    $tenantB = Tenant::factory()->create(['slug' => 'proc-beta']);

    $adminA = makeProcUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeProcUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $pipelineA = app(SeedDefaultPipeline::class)->execute($tenantA);
    app(SeedDefaultProcessingRules::class)->execute($tenantA);
    app(SeedDefaultPipeline::class)->execute($tenantB);

    $taskA = app(TenantContext::class)->runAs($tenantA, function () use ($tenantA, $adminA, $pipelineA): ProcessingTask {
        return ProcessingTask::factory()->create([
            'tenant_id' => $tenantA->id,
            'application_id' => Application::factory()->create([
                'tenant_id' => $tenantA->id,
                'pipeline_definition_id' => $pipelineA->id,
                'current_stage_id' => $pipelineA->stages->firstOrFail()->id,
                'created_by' => $adminA->id,
            ])->id,
            'created_by' => $adminA->id,
        ]);
    });

    Sanctum::actingAs($adminB);
    $hostB = procHost($tenantB->slug);

    getJson("{$hostB}/api/v1/processing/tasks")->assertOk()->assertJsonCount(0, 'data');
    getJson("{$hostB}/api/v1/processing/tasks/{$taskA->id}")->assertNotFound();
    putJson("{$hostB}/api/v1/processing/tasks/{$taskA->id}", ['status' => ProcessingTaskCatalog::STATUS_CANCELLED])->assertNotFound();
    deleteJson("{$hostB}/api/v1/processing/tasks/{$taskA->id}")->assertNotFound();

    $countsInB = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        /** @var object{c: int|string} $tasksRow */
        $tasksRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM processing_tasks');
        /** @var object{c: int|string} $attachRow */
        $attachRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM processing_task_attachments');
        $foreignRules = DB::connection('pgsql')->select(
            'SELECT id FROM processing_transition_rules WHERE tenant_id != ?',
            [$tenantB->id]
        );

        return [
            'tasks' => (int) $tasksRow->c,
            'attachments' => (int) $attachRow->c,
            'foreign_rules' => count($foreignRules),
        ];
    });

    expect($countsInB)->toBe(['tasks' => 0, 'attachments' => 0, 'foreign_rules' => 0]);

    // Fail-closed check: unset app.current_tenant returns 0 rows.
    $ruleCountUnset = ProcessingTransitionRule::query()->withoutGlobalScopes()->count();
    expect($ruleCountUnset)->toBe(0);
})->group('tenant-leakage');
