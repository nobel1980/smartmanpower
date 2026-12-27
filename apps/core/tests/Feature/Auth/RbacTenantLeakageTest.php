<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

it('seeds all five default roles per tenant with expected permissions', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'roles-seed']);
    app(SeedTenantRoles::class)->execute($tenant);

    app(TenantContext::class)->runAs($tenant, function () use ($tenant): void {
        $roles = Role::query()->pluck('name')->sort()->values()->all();
        expect($roles)->toBe([
            RoleCatalog::ACCOUNTANT,
            RoleCatalog::AGENCY_ADMIN,
            RoleCatalog::FIELD_AGENT,
            RoleCatalog::PROCESSING_OFFICER,
            RoleCatalog::RECRUITER,
        ]);

        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(RoleCatalog::AGENCY_ADMIN);
        expect($admin->can('branches.manage'))->toBeTrue()
            ->and($admin->can('finance.manage'))->toBeTrue();

        $agent = User::factory()->create(['tenant_id' => $tenant->id]);
        $agent->assignRole(RoleCatalog::FIELD_AGENT);
        expect($agent->can('candidates.create'))->toBeTrue()
            ->and($agent->can('branches.manage'))->toBeFalse()
            ->and($agent->can('finance.view'))->toBeFalse();
    });
});

it('isolates Spatie roles, permissions, and caches across tenants including raw SQL', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'rbac-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'rbac-b']);
    $seeder = app(SeedTenantRoles::class);
    $context = app(TenantContext::class);

    $seeder->execute($tenantA);
    $seeder->execute($tenantB);

    $adminA = $context->runAs($tenantA, function () use ($tenantA): User {
        $user = User::factory()->create(['tenant_id' => $tenantA->id]);
        $user->assignRole(RoleCatalog::AGENCY_ADMIN);
        $user->givePermissionTo('finance.manage');

        // Warm Tenant A's Spatie cache.
        expect($user->hasRole(RoleCatalog::AGENCY_ADMIN))->toBeTrue()
            ->and($user->can('branches.manage'))->toBeTrue();

        return $user;
    });

    // Evaluating Tenant A's admin inside Tenant B context yields zero roles & permissions.
    $context->runAs($tenantB, function () use ($adminA): void {
        $adminA->unsetRelation('roles')->unsetRelation('permissions');

        expect($adminA->getRoleNames()->all())->toBe([])
            ->and($adminA->getAllPermissions()->all())->toBe([])
            ->and($adminA->can('branches.manage'))->toBeFalse()
            ->and($adminA->can('finance.manage'))->toBeFalse();
    });

    // Raw SQL under Tenant B sees only Tenant B's roles and ZERO of Tenant A's assignments.
    $inspection = DB::connection('pgsql')->transaction(function () use ($tenantA, $tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        return [
            'foreign_roles' => DB::connection('pgsql')->select('SELECT id FROM roles WHERE tenant_id = ?', [$tenantA->id]),
            'own_roles_count' => count(DB::connection('pgsql')->select('SELECT id FROM roles')),
            'model_has_roles' => DB::connection('pgsql')->select('SELECT role_id FROM model_has_roles'),
            'model_has_permissions' => DB::connection('pgsql')->select('SELECT permission_id FROM model_has_permissions'),
        ];
    });

    expect($inspection['foreign_roles'])->toBeEmpty()
        ->and($inspection['own_roles_count'])->toBe(5)
        ->and($inspection['model_has_roles'])->toBeEmpty()
        ->and($inspection['model_has_permissions'])->toBeEmpty();

    // Unset context fails closed on roles & pivots.
    expect(DB::connection('pgsql')->select('SELECT id FROM roles'))->toBeEmpty()
        ->and(DB::connection('pgsql')->select('SELECT role_id FROM model_has_roles'))->toBeEmpty()
        ->and(DB::connection('pgsql')->select('SELECT permission_id FROM model_has_permissions'))->toBeEmpty();
})->group('tenant-leakage');
