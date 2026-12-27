<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Policies\BranchPolicy;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function tenantHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function createTenantUserWithRole(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

it('requires authentication for branches endpoints', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'auth-req']);

    getJson(tenantHost($tenant->slug).'/api/v1/branches')->assertUnauthorized();
});

it('supports full CRUD for the active tenant via subdomain and without subdomain', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'agency-one']);
    $user = createTenantUserWithRole($tenant, RoleCatalog::AGENCY_ADMIN);

    Sanctum::actingAs($user);

    // Create via subdomain.
    $createResponse = postJson(tenantHost($tenant->slug).'/api/v1/branches', [
        'name' => 'Dhaka Main',
        'code' => 'DHK-01',
        'city' => 'Dhaka',
    ])->assertCreated();

    $branchId = (string) $createResponse->json('data.id');
    expect($createResponse->json('data.tenant_id'))->toBe($tenant->id);

    // List without subdomain (resolves from authenticated user).
    getJson('/api/v1/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $branchId);

    // Show.
    getJson(tenantHost($tenant->slug)."/api/v1/branches/{$branchId}")
        ->assertOk()
        ->assertJsonPath('data.code', 'DHK-01');

    // Update.
    patchJson(tenantHost($tenant->slug)."/api/v1/branches/{$branchId}", [
        'name' => 'Dhaka HQ',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Dhaka HQ');

    // Delete.
    deleteJson(tenantHost($tenant->slug)."/api/v1/branches/{$branchId}")
        ->assertNoContent();

    getJson(tenantHost($tenant->slug)."/api/v1/branches/{$branchId}")
        ->assertNotFound();
});

it('allows Field Agent to view branches but forbids create, update, and delete', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'field-agent-co']);
    $agent = createTenantUserWithRole($tenant, RoleCatalog::FIELD_AGENT);
    $branch = app(TenantContext::class)->runAs(
        $tenant,
        fn (): Branch => Branch::factory()->create(['name' => 'Read Only HQ', 'code' => 'RO-1'])
    );

    Sanctum::actingAs($agent);

    getJson(tenantHost($tenant->slug).'/api/v1/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    getJson(tenantHost($tenant->slug)."/api/v1/branches/{$branch->id}")
        ->assertOk();

    postJson(tenantHost($tenant->slug).'/api/v1/branches', [
        'name' => 'Blocked Branch',
        'code' => 'BLK-1',
    ])->assertForbidden();

    patchJson(tenantHost($tenant->slug)."/api/v1/branches/{$branch->id}", [
        'name' => 'Blocked Update',
    ])->assertForbidden();

    deleteJson(tenantHost($tenant->slug)."/api/v1/branches/{$branch->id}")
        ->assertForbidden();
});

it('isolates branches across tenants on every API endpoint', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $context = app(TenantContext::class);

    $branchA = $context->runAs($tenantA, fn (): Branch => Branch::factory()->create([
        'name' => 'Alpha Office',
        'code' => 'ALP',
    ]));

    $userB = createTenantUserWithRole($tenantB, RoleCatalog::AGENCY_ADMIN);

    Sanctum::actingAs($userB);

    getJson(tenantHost($tenantB->slug).'/api/v1/branches')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    getJson(tenantHost($tenantB->slug)."/api/v1/branches/{$branchA->id}")
        ->assertNotFound();

    patchJson(tenantHost($tenantB->slug)."/api/v1/branches/{$branchA->id}", [
        'name' => 'Hijacked',
    ])->assertNotFound();

    deleteJson(tenantHost($tenantB->slug)."/api/v1/branches/{$branchA->id}")
        ->assertNotFound();

    // Ensure tenant A's branch was not modified or deleted.
    $stillThere = $context->runAs($tenantA, fn (): ?Branch => Branch::query()->find($branchA->id));
    expect($stillThere)->not->toBeNull()
        ->and($stillThere?->name)->toBe('Alpha Office');
})->group('tenant-leakage');

it('rejects requests where the authenticated user does not belong to the subdomain tenant', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'mismatch-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'mismatch-b']);

    $userA = createTenantUserWithRole($tenantA, RoleCatalog::AGENCY_ADMIN);

    Sanctum::actingAs($userA);

    getJson(tenantHost($tenantB->slug).'/api/v1/branches')
        ->assertForbidden();
})->group('tenant-leakage');

it('returns 404 for unknown or suspended tenant subdomains', function (): void {
    $suspended = Tenant::factory()->suspended()->create(['slug' => 'suspended-co']);
    $user = createTenantUserWithRole($suspended, RoleCatalog::AGENCY_ADMIN);

    Sanctum::actingAs($user);

    getJson(tenantHost('does-not-exist').'/api/v1/branches')->assertNotFound();
    getJson(tenantHost($suspended->slug).'/api/v1/branches')->assertNotFound();
    getJson('/api/v1/branches')->assertNotFound();
})->group('tenant-leakage');

it('authorizes branch access strictly within the same tenant via BranchPolicy', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'policy-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'policy-b']);
    $context = app(TenantContext::class);

    $userA = createTenantUserWithRole($tenantA, RoleCatalog::AGENCY_ADMIN);
    $userB = createTenantUserWithRole($tenantB, RoleCatalog::AGENCY_ADMIN);
    $branchA = $context->runAs($tenantA, fn (): Branch => Branch::factory()->create());

    $policy = new BranchPolicy;

    $context->runAs($tenantA, function () use ($policy, $userA, $branchA): void {
        expect($policy->viewAny($userA))->toBeTrue()
            ->and($policy->create($userA))->toBeTrue()
            ->and($policy->view($userA, $branchA))->toBeTrue()
            ->and($policy->update($userA, $branchA))->toBeTrue()
            ->and($policy->delete($userA, $branchA))->toBeTrue();
    });

    $context->runAs($tenantB, function () use ($policy, $userB, $branchA): void {
        expect($policy->view($userB, $branchA))->toBeFalse()
            ->and($policy->update($userB, $branchA))->toBeFalse()
            ->and($policy->delete($userB, $branchA))->toBeFalse();
    });
})->group('tenant-leakage');
