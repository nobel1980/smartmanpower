<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Policies\AuditLogPolicy;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditRedactor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeader;

function auditTenantHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeAuditUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

it('makes audit_logs strictly append-only at model, runtime role, and trigger layers', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'audit-immutable']);
    $context = app(TenantContext::class);

    /** @var AuditLog $log */
    $log = $context->runAs($tenant, function (): AuditLog {
        $branch = Branch::factory()->create(['name' => 'HQ', 'code' => 'HQ1']);

        /** @var AuditLog $entry */
        $entry = AuditLog::query()->where('auditable_id', $branch->id)->firstOrFail();

        return $entry;
    });

    // 1. Eloquent model events block update & delete.
    expect(fn () => $context->runAs($tenant, fn (): bool => $log->update(['event' => 'tampered'])))
        ->toThrow(LogicException::class);

    expect(fn () => $context->runAs($tenant, fn (): ?bool => $log->delete()))
        ->toThrow(LogicException::class);

    // 2. Runtime role (app_runtime) lacks UPDATE/DELETE privileges.
    expect(fn () => DB::connection('pgsql')->transaction(function () use ($tenant, $log): void {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);
        DB::connection('pgsql')->update("UPDATE audit_logs SET event = 'tampered' WHERE id = ?", [$log->id]);
    }))->toThrow(QueryException::class);

    expect(fn () => DB::connection('pgsql')->transaction(function () use ($tenant, $log): void {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);
        DB::connection('pgsql')->delete('DELETE FROM audit_logs WHERE id = ?', [$log->id]);
    }))->toThrow(QueryException::class);

    // 3. Even the schema owner (app_migrator) is blocked by the append_only trigger.
    expect(fn () => DB::connection('pgsql_migrator')->transaction(function () use ($tenant, $log): void {
        DB::connection('pgsql_migrator')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);
        DB::connection('pgsql_migrator')->update("UPDATE audit_logs SET event = 'tampered' WHERE id = ?", [$log->id]);
    }))->toThrow(QueryException::class);

    expect(fn () => DB::connection('pgsql_migrator')->transaction(function () use ($tenant, $log): void {
        DB::connection('pgsql_migrator')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenant->id]);
        DB::connection('pgsql_migrator')->delete('DELETE FROM audit_logs WHERE id = ?', [$log->id]);
    }))->toThrow(QueryException::class);

    // Confirm row is intact.
    $stillThere = $context->runAs($tenant, fn (): ?AuditLog => AuditLog::query()->find($log->id));
    expect($stillThere)->not->toBeNull()
        ->and($stillThere?->event)->toBe('created');
})->group('tenant-leakage');

it('records created, updated diffs, deleted events, and HTTP context on branch mutations', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'audit-http']);
    $admin = makeAuditUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = auditTenantHost($tenant->slug);
    $reqId = 'req-audit-test-001';

    Sanctum::actingAs($admin);

    $createResponse = withHeader('X-Request-Id', $reqId)
        ->withHeader('User-Agent', 'SmartManpowerTest/1.0')
        ->postJson("{$host}/api/v1/branches", [
            'name' => 'Dhaka Office',
            'code' => 'DHK',
            'city' => 'Dhaka',
        ])
        ->assertCreated()
        ->assertHeader('X-Request-Id', $reqId);

    $branchId = (string) $createResponse->json('data.id');

    withHeader('X-Request-Id', 'req-audit-test-002')
        ->patchJson("{$host}/api/v1/branches/{$branchId}", [
            'name' => 'Dhaka HQ',
        ])
        ->assertOk()
        ->assertHeader('X-Request-Id', 'req-audit-test-002');

    // No-op update should not create an updated audit row.
    withHeader('X-Request-Id', 'req-audit-test-noop')
        ->patchJson("{$host}/api/v1/branches/{$branchId}", [
            'name' => 'Dhaka HQ',
        ])
        ->assertOk();

    withHeader('X-Request-Id', 'req-audit-test-003')
        ->deleteJson("{$host}/api/v1/branches/{$branchId}")
        ->assertNoContent();

    $logs = app(TenantContext::class)->runAs(
        $tenant,
        fn () => AuditLog::query()
            ->where('auditable_id', $branchId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
    );

    expect($logs)->toHaveCount(3);

    $created = $logs->firstWhere('event', 'created');
    $updated = $logs->firstWhere('event', 'updated');
    $deleted = $logs->firstWhere('event', 'deleted');

    expect($created)->not->toBeNull()
        ->and($created?->actor_id)->toBe($admin->id)
        ->and($created?->request_id)->toBe($reqId)
        ->and($created?->user_agent)->toBe('SmartManpowerTest/1.0')
        ->and($created?->ip_address)->not->toBeNull()
        ->and($created?->before)->toBeNull()
        ->and($created?->after['name'] ?? null)->toBe('Dhaka Office');

    expect($updated)->not->toBeNull()
        ->and($updated?->request_id)->toBe('req-audit-test-002')
        ->and($updated?->before)->toBe(['name' => 'Dhaka Office'])
        ->and($updated?->after)->toBe(['name' => 'Dhaka HQ']);

    expect($deleted)->not->toBeNull()
        ->and($deleted?->request_id)->toBe('req-audit-test-003')
        ->and($deleted?->before['code'] ?? null)->toBe('DHK')
        ->and($deleted?->after)->toBeNull();
});

it('redacts credentials and PII fields from automatic and manual audit logs', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'audit-redact']);
    $context = app(TenantContext::class);

    $user = $context->runAs($tenant, function () use ($tenant): User {
        $u = User::factory()->create(['tenant_id' => $tenant->id]);
        $u->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => ['abcde-12345'],
        ])->save();

        return $u;
    });

    $userLogs = $context->runAs(
        $tenant,
        fn () => AuditLog::query()->where('auditable_id', $user->id)->get()
    );

    $createdLog = $userLogs->firstWhere('event', 'created');
    $updatedLog = $userLogs->firstWhere('event', 'updated');

    expect($createdLog?->after['password'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($createdLog?->after['remember_token'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($updatedLog?->after['two_factor_secret'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($updatedLog?->after['two_factor_recovery_codes'] ?? null)->toBe(AuditRedactor::REDACTED);

    $manualLog = $context->runAs($tenant, function () use ($user): ?AuditLog {
        return app(AuditLogger::class)->record(
            event: 'exported',
            auditable: $user,
            before: [
                'passport_number' => 'A12345678',
                'national_id' => '1990123456789',
                'medical_result' => 'FIT',
                'passport_no_encrypted' => 'cipher-text',
                'passport_no_bidx' => 'hmac-digest',
                'nested' => [
                    'gamca_slip' => 'secret-slip',
                    'safe_label' => 'Dhaka',
                ],
            ],
            after: ['status' => 'ok'],
        );
    });

    expect($manualLog)->not->toBeNull()
        ->and($manualLog?->before['passport_number'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($manualLog?->before['national_id'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($manualLog?->before['medical_result'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($manualLog?->before['passport_no_encrypted'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($manualLog?->before['passport_no_bidx'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($manualLog?->before['nested']['gamca_slip'] ?? null)->toBe(AuditRedactor::REDACTED)
        ->and($manualLog?->before['nested']['safe_label'] ?? null)->toBe('Dhaka');
});

it('records viewed events for sensitive records', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'audit-view']);
    $admin = makeAuditUser($tenant, RoleCatalog::AGENCY_ADMIN);

    $log = app(TenantContext::class)->runAs($tenant, function () use ($admin): ?AuditLog {
        $branch = Branch::factory()->create(['name' => 'Sensitive Branch', 'code' => 'SB1']);

        return app(AuditLogger::class)->recordViewed($branch, $admin);
    });

    expect($log)->not->toBeNull()
        ->and($log?->event)->toBe('viewed')
        ->and($log?->actor_id)->toBe($admin->id)
        ->and($log?->request_id)->not->toBeEmpty();
});

it('enforces RBAC and strict cross-tenant isolation on /api/v1/audit-logs and raw SQL', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'audit-iso-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'audit-iso-b']);
    $context = app(TenantContext::class);

    $adminA = makeAuditUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $fieldAgentA = makeAuditUser($tenantA, RoleCatalog::FIELD_AGENT);
    $recruiterA = makeAuditUser($tenantA, RoleCatalog::RECRUITER);
    $adminB = makeAuditUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    /** @var AuditLog $logA */
    $logA = $context->runAs($tenantA, function (): AuditLog {
        $branch = Branch::factory()->create(['name' => 'Alpha Secret', 'code' => 'AS1']);

        /** @var AuditLog $entry */
        $entry = AuditLog::query()->where('auditable_id', $branch->id)->firstOrFail();

        return $entry;
    });

    // Policy rejects mutating actions even for Agency Admin.
    $policy = new AuditLogPolicy;
    $context->runAs($tenantA, function () use ($policy, $adminA, $logA): void {
        expect($policy->viewAny($adminA))->toBeTrue()
            ->and($policy->view($adminA, $logA))->toBeTrue()
            ->and($policy->create($adminA))->toBeFalse()
            ->and($policy->update($adminA, $logA))->toBeFalse()
            ->and($policy->delete($adminA, $logA))->toBeFalse();
    });

    // Agency Admin A can list, filter, and show Tenant A logs.
    Sanctum::actingAs($adminA);
    getJson(auditTenantHost($tenantA->slug).'/api/v1/audit-logs?event=created')
        ->assertOk();
    getJson(auditTenantHost($tenantA->slug)."/api/v1/audit-logs/{$logA->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $logA->id);

    // Non-admin roles get 403.
    Sanctum::actingAs($fieldAgentA);
    getJson(auditTenantHost($tenantA->slug).'/api/v1/audit-logs')->assertForbidden();

    Sanctum::actingAs($recruiterA);
    getJson(auditTenantHost($tenantA->slug).'/api/v1/audit-logs')->assertForbidden();

    // Tenant B admin gets 404 on Tenant A log and never sees Tenant A rows in index.
    Sanctum::actingAs($adminB);
    $listB = getJson(auditTenantHost($tenantB->slug).'/api/v1/audit-logs')->assertOk();
    /** @var list<array{id: string, tenant_id: string}> $itemsB */
    $itemsB = $listB->json('data');
    expect(array_column($itemsB, 'id'))->not->toContain($logA->id);
    foreach ($itemsB as $item) {
        expect($item['tenant_id'])->toBe($tenantB->id);
    }

    getJson(auditTenantHost($tenantB->slug)."/api/v1/audit-logs/{$logA->id}")->assertNotFound();

    // Raw SQL under Tenant B sees 0 Tenant A audit rows; unset context fails closed.
    $foreignRows = DB::connection('pgsql')->transaction(function () use ($tenantA, $tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        return DB::connection('pgsql')->select('SELECT id FROM audit_logs WHERE tenant_id = ?', [$tenantA->id]);
    });
    expect($foreignRows)->toBeEmpty();
    expect(DB::connection('pgsql')->select('SELECT id FROM audit_logs'))->toBeEmpty();
})->group('tenant-leakage');
