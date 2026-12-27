<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditRedactor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function candHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeCandUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $u = User::factory()->create(['tenant_id' => $tenant->id]);
        $u->assignRole($roleName);

        return $u;
    });
}

it('creates, encrypts PII, searches via blind index, updates nested records, logs viewed, and soft deletes', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'cand-crud']);
    $admin = makeCandUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = candHost($tenant->slug);

    $branch = app(TenantContext::class)->runAs(
        $tenant,
        fn (): Branch => Branch::factory()->create(['name' => 'Dhaka HQ', 'code' => 'DHK'])
    );
    $subAgent = app(TenantContext::class)->runAs(
        $tenant,
        fn (): SubAgent => SubAgent::factory()->create(['name' => 'Agent One', 'code' => 'AG1', 'branch_id' => $branch->id])
    );

    Sanctum::actingAs($admin);

    // Create candidate with PII + nested skills + experiences.
    $createRes = postJson("{$host}/api/v1/candidates", [
        'full_name' => 'Kamrul Hasan',
        'gender' => 'male',
        'primary_trade' => 'Electrician',
        'phone' => '01712-345678',
        'district' => 'Cumilla',
        'branch_id' => $branch->id,
        'sub_agent_id' => $subAgent->id,
        'passport_no' => 'a0987 6543',
        'passport_expiry_date' => '2031-05-01',
        'national_id' => '1990123456789',
        'skills' => [
            ['name' => 'House Wiring', 'level' => 'expert', 'years_of_experience' => 5],
        ],
        'experiences' => [
            ['job_title' => 'Electrician', 'employer_name' => 'Dhaka Power', 'country' => 'Bangladesh', 'start_date' => '2020-01-01'],
        ],
    ])->assertCreated();

    $candidateId = (string) $createRes->json('data.id');
    expect($createRes->json('data.passport_no'))->toBe('A09876543')
        ->and($createRes->json('data.passport_no_last4'))->toBe('6543')
        ->and($createRes->json('data.national_id_last4'))->toBe('6789')
        ->and($createRes->json('data.phone_normalized'))->toBe('+8801712345678')
        ->and($createRes->json('data.skills'))->toHaveCount(1)
        ->and($createRes->json('data.experiences'))->toHaveCount(1);

    // Raw DB columns must store encrypted ciphertext + 64-char hex blind indexes (never plaintext).
    /** @var object{passport_no_encrypted: string|null, passport_no_bidx: string|null, national_id_encrypted: string|null, national_id_bidx: string|null}|null $raw */
    $raw = DB::connection('pgsql')->transaction(function () use ($tenant, $candidateId): ?object {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);

        return DB::connection('pgsql')->selectOne(
            'SELECT passport_no_encrypted, passport_no_bidx, national_id_encrypted, national_id_bidx FROM candidates WHERE id = ?',
            [$candidateId]
        );
    });

    expect($raw)->not->toBeNull()
        ->and($raw?->passport_no_encrypted)->not->toBe('A09876543')
        ->and($raw?->national_id_encrypted)->not->toBe('1990123456789')
        ->and(strlen((string) $raw?->passport_no_bidx))->toBe(64)
        ->and(strlen((string) $raw?->national_id_bidx))->toBe(64);

    // List endpoint masks PII (no plaintext passport_no/national_id).
    $listRes = getJson("{$host}/api/v1/candidates?search=A09876543")->assertOk()->assertJsonCount(1, 'data');
    expect($listRes->json('data.0'))->not->toHaveKeys(['passport_no', 'national_id'])
        ->and($listRes->json('data.0.passport_no_last4'))->toBe('6543');

    // Exact search by NID via blind index + filters.
    getJson("{$host}/api/v1/candidates?search=1990123456789&branch_id={$branch->id}&sub_agent_id={$subAgent->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Detail endpoint returns decrypted PII and logs a `viewed` audit entry.
    getJson("{$host}/api/v1/candidates/{$candidateId}")
        ->assertOk()
        ->assertJsonPath('data.passport_no', 'A09876543');

    // Audit logs redact all PII fields.
    $auditLogs = app(TenantContext::class)->runAs(
        $tenant,
        fn () => AuditLog::query()->where('auditable_id', $candidateId)->get()
    );
    $createdLog = $auditLogs->firstWhere('event', 'created');
    $viewedLog = $auditLogs->firstWhere('event', 'viewed');
    expect($viewedLog)->not->toBeNull()
        ->and($createdLog?->after['passport_no_encrypted'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($createdLog?->after['passport_no_bidx'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($createdLog?->after['national_id_encrypted'] ?? null)->toBe(AuditRedactor::REDACTED);

    // Update + sync nested skills.
    patchJson("{$host}/api/v1/candidates/{$candidateId}", [
        'primary_trade' => 'Industrial Electrician',
        'skills' => [
            ['name' => 'PLC Wiring', 'level' => 'intermediate', 'years_of_experience' => 2],
            ['name' => 'Solar Installation', 'level' => 'beginner', 'years_of_experience' => 1],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.primary_trade', 'Industrial Electrician')
        ->assertJsonCount(2, 'data.skills');

    // Soft delete removes from default queries.
    deleteJson("{$host}/api/v1/candidates/{$candidateId}")->assertNoContent();
    getJson("{$host}/api/v1/candidates/{$candidateId}")->assertNotFound();
    getJson("{$host}/api/v1/candidates")->assertOk()->assertJsonCount(0, 'data');
});

it('detects duplicates by passport and normalized phone within a tenant while allowing cross-tenant reuse', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'dup-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'dup-b']);
    $adminA = makeCandUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeCandUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    Sanctum::actingAs($adminA);
    postJson(candHost($tenantA->slug).'/api/v1/candidates', [
        'full_name' => 'First Candidate',
        'phone' => '01799000001',
        'passport_no' => 'B11223344',
    ])->assertCreated();

    // Live check endpoint detects both reasons.
    $dupCheck = postJson(candHost($tenantA->slug).'/api/v1/candidates/check-duplicates', [
        'phone' => '+8801799-000001',
        'passport_no' => 'b11223344',
    ])->assertOk();

    expect($dupCheck->json('data.0.reasons'))->toBe(['passport_no', 'phone']);

    // Duplicate passport is strictly blocked (422).
    postJson(candHost($tenantA->slug).'/api/v1/candidates', [
        'full_name' => 'Duplicate Passport',
        'phone' => '01799000009',
        'passport_no' => 'b11223344',
    ])->assertUnprocessable()->assertJsonValidationErrors(['passport_no']);

    // Duplicate phone is blocked by default, allowed when allow_duplicate_phone=true.
    postJson(candHost($tenantA->slug).'/api/v1/candidates', [
        'full_name' => 'Brother Same Phone',
        'phone' => '+8801799000001',
    ])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

    postJson(candHost($tenantA->slug).'/api/v1/candidates', [
        'full_name' => 'Brother Same Phone',
        'phone' => '+8801799000001',
        'allow_duplicate_phone' => true,
    ])->assertCreated();

    // Same passport & phone in Tenant B succeeds (tenants are completely independent).
    Sanctum::actingAs($adminB);
    postJson(candHost($tenantB->slug).'/api/v1/candidates', [
        'full_name' => 'Tenant B Candidate',
        'phone' => '01799000001',
        'passport_no' => 'B11223344',
    ])->assertCreated();
})->group('tenant-leakage');

it('enforces RBAC across Field Agent, Accountant, Recruiter, and Agency Admin', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'cand-rbac']);
    $fieldAgent = makeCandUser($tenant, RoleCatalog::FIELD_AGENT);
    $accountant = makeCandUser($tenant, RoleCatalog::ACCOUNTANT);
    $recruiter = makeCandUser($tenant, RoleCatalog::RECRUITER);
    $admin = makeCandUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = candHost($tenant->slug);

    // Accountant can view but cannot create/update/delete.
    Sanctum::actingAs($accountant);
    getJson("{$host}/api/v1/candidates")->assertOk();
    postJson("{$host}/api/v1/candidates", ['full_name' => 'Nope', 'phone' => '01700000001'])->assertForbidden();

    // Field Agent can view & create, cannot update or delete.
    Sanctum::actingAs($fieldAgent);
    $id = (string) postJson("{$host}/api/v1/candidates", [
        'full_name' => 'Field Added',
        'phone' => '01700000002',
    ])->assertCreated()->json('data.id');
    patchJson("{$host}/api/v1/candidates/{$id}", ['full_name' => 'Edit Fail'])->assertForbidden();
    deleteJson("{$host}/api/v1/candidates/{$id}")->assertForbidden();

    // Recruiter can update, cannot delete.
    Sanctum::actingAs($recruiter);
    patchJson("{$host}/api/v1/candidates/{$id}", ['full_name' => 'Recruiter Edit'])->assertOk();
    deleteJson("{$host}/api/v1/candidates/{$id}")->assertForbidden();

    // Agency Admin can delete.
    Sanctum::actingAs($admin);
    deleteJson("{$host}/api/v1/candidates/{$id}")->assertNoContent();
});

it('isolates candidates, skills, experiences, and sub-agents across tenants via raw SQL and HTTP', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'cand-iso-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'cand-iso-b']);
    $adminA = makeCandUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeCandUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $branchA = app(TenantContext::class)->runAs($tenantA, fn (): Branch => Branch::factory()->create());
    $subAgentA = app(TenantContext::class)->runAs($tenantA, fn (): SubAgent => SubAgent::factory()->create(['branch_id' => $branchA->id]));

    Sanctum::actingAs($adminA);
    $candAId = (string) postJson(candHost($tenantA->slug).'/api/v1/candidates', [
        'full_name' => 'Alpha Candidate',
        'phone' => '01711111111',
        'branch_id' => $branchA->id,
        'sub_agent_id' => $subAgentA->id,
        'passport_no' => 'C55556666',
        'skills' => [['name' => 'Welding']],
        'experiences' => [['job_title' => 'Welder']],
    ])->assertCreated()->json('data.id');

    // Tenant B cannot read/update/delete or search Tenant A's candidate, nor reference Tenant A's branch/sub-agent.
    Sanctum::actingAs($adminB);
    getJson(candHost($tenantB->slug).'/api/v1/candidates?search=C55556666')->assertOk()->assertJsonCount(0, 'data');
    getJson(candHost($tenantB->slug)."/api/v1/candidates/{$candAId}")->assertNotFound();
    patchJson(candHost($tenantB->slug)."/api/v1/candidates/{$candAId}", ['full_name' => 'Hijack'])->assertNotFound();
    deleteJson(candHost($tenantB->slug)."/api/v1/candidates/{$candAId}")->assertNotFound();
    postJson(candHost($tenantB->slug).'/api/v1/candidates', [
        'full_name' => 'Cross FK',
        'phone' => '01722222222',
        'branch_id' => $branchA->id,
        'sub_agent_id' => $subAgentA->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['branch_id', 'sub_agent_id']);

    // Raw SQL under Tenant B sees ZERO rows in all 4 tables; unset context fails closed.
    $rows = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        return [
            'candidates' => DB::connection('pgsql')->select('SELECT id FROM candidates'),
            'skills' => DB::connection('pgsql')->select('SELECT id FROM candidate_skills'),
            'experiences' => DB::connection('pgsql')->select('SELECT id FROM candidate_experiences'),
            'sub_agents' => DB::connection('pgsql')->select('SELECT id FROM sub_agents'),
        ];
    });

    expect($rows['candidates'])->toBeEmpty()
        ->and($rows['skills'])->toBeEmpty()
        ->and($rows['experiences'])->toBeEmpty()
        ->and($rows['sub_agents'])->toBeEmpty();

    expect(DB::connection('pgsql')->select('SELECT id FROM candidates'))->toBeEmpty()
        ->and(DB::connection('pgsql')->select('SELECT id FROM candidate_skills'))->toBeEmpty()
        ->and(DB::connection('pgsql')->select('SELECT id FROM candidate_experiences'))->toBeEmpty()
        ->and(DB::connection('pgsql')->select('SELECT id FROM sub_agents'))->toBeEmpty();

    // Ensure Tenant A record is intact.
    $stillThere = app(TenantContext::class)->runAs($tenantA, fn (): ?Candidate => Candidate::query()->find($candAId));
    expect($stillThere)->not->toBeNull();
})->group('tenant-leakage');
