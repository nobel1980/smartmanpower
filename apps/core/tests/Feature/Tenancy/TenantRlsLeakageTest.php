<?php

use App\Domain\Agency\Models\Branch;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\Contracts\TenantAware;
use App\Support\Tenancy\Middleware\SetTenantForJob;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function setPgTenant(string $tenantId): void
{
    DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantId]);
}

it('fails closed when app.current_tenant is unset', function (): void {
    $tenant = Tenant::factory()->create();

    app(TenantContext::class)->runAs($tenant, function (): void {
        Branch::factory()->create(['name' => 'Dhaka HQ', 'code' => 'DHK']);
    });

    // Outside runAs, app.current_tenant is unset -> raw SQL returns 0 rows.
    $rows = DB::connection('pgsql')->select('SELECT id, name FROM branches');

    expect($rows)->toBeEmpty();
    expect(Branch::query()->count())->toBe(0);
})->group('tenant-leakage');

it('prevents tenant B from reading, updating, deleting, or inserting tenant A branches via raw SQL', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'alpha-rls']);
    $tenantB = Tenant::factory()->create(['slug' => 'beta-rls']);
    $context = app(TenantContext::class);

    /** @var Branch $branchA */
    $branchA = $context->runAs($tenantA, fn (): Branch => Branch::factory()->create([
        'name' => 'Alpha HQ',
        'code' => 'ALP',
    ]));

    /** @var Branch $branchB */
    $branchB = $context->runAs($tenantB, fn (): Branch => Branch::factory()->create([
        'name' => 'Beta HQ',
        'code' => 'BET',
    ]));

    DB::connection('pgsql')->transaction(function () use ($tenantA, $tenantB, $branchA, $branchB): void {
        setPgTenant($tenantB->id);

        // SELECT sees only tenant B rows.
        $visibleIds = array_column(
            DB::connection('pgsql')->select('SELECT id FROM branches'),
            'id'
        );
        expect($visibleIds)->toBe([$branchB->id])
            ->and($visibleIds)->not->toContain($branchA->id);

        // UPDATE on tenant A row affects 0 rows.
        $updated = DB::connection('pgsql')->update(
            "UPDATE branches SET name = 'pwned' WHERE id = ?",
            [$branchA->id]
        );
        expect($updated)->toBe(0);

        // DELETE on tenant A row affects 0 rows.
        $deleted = DB::connection('pgsql')->delete(
            'DELETE FROM branches WHERE id = ?',
            [$branchA->id]
        );
        expect($deleted)->toBe(0);

        // INSERT forging tenant A's tenant_id is rejected by WITH CHECK.
        expect(fn () => DB::connection('pgsql')->transaction(function () use ($tenantA): void {
            DB::connection('pgsql')->insert(
                'INSERT INTO branches (id, tenant_id, name, code, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, true, now(), now())',
                [(string) Str::uuid(), $tenantA->id, 'Spoofed', 'SPF']
            );
        }))->toThrow(QueryException::class);
    });

    // Verify tenant A's row is completely untouched.
    $freshA = $context->runAs($tenantA, fn (): ?Branch => Branch::query()->find($branchA->id));
    expect($freshA)->not->toBeNull()
        ->and($freshA?->name)->toBe('Alpha HQ');
})->group('tenant-leakage');

it('enforces RLS on the users table via raw SQL', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'users-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'users-b']);
    $context = app(TenantContext::class);

    $userA = $context->runAs($tenantA, fn (): User => User::factory()->create(['tenant_id' => $tenantA->id]));
    $userB = $context->runAs($tenantB, fn (): User => User::factory()->create(['tenant_id' => $tenantB->id]));

    $visibleIds = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        setPgTenant($tenantB->id);

        return array_column(
            DB::connection('pgsql')->select('SELECT id FROM users'),
            'id'
        );
    });

    expect($visibleIds)->toBe([$userB->id])
        ->and($visibleIds)->not->toContain($userA->id);

    // Unset context fails closed.
    expect(DB::connection('pgsql')->select('SELECT id FROM users'))->toBeEmpty();
})->group('tenant-leakage');

it('auto-fills tenant_id and scopes Eloquent reads via BelongsToTenant', function (): void {
    $tenantA = Tenant::factory()->create(['slug' => 'eloquent-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'eloquent-b']);
    $context = app(TenantContext::class);

    $branchA = $context->runAs($tenantA, fn (): Branch => Branch::query()->create([
        'name' => 'Sylhet Branch',
        'code' => 'SYL',
    ]));

    expect($branchA->tenant_id)->toBe($tenantA->id);

    $context->runAs($tenantB, function () use ($branchA): void {
        expect(Branch::query()->find($branchA->id))->toBeNull();
    });
})->group('tenant-leakage');

it('sets and clears tenant context for TenantAware jobs via SetTenantForJob', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'job-tenant']);
    $branch = app(TenantContext::class)->runAs($tenant, fn (): Branch => Branch::factory()->create([
        'name' => 'Job Branch',
        'code' => 'JOB',
    ]));

    $job = new class($tenant->id) implements TenantAware
    {
        public function __construct(private readonly string $id) {}

        public function tenantId(): string
        {
            return $this->id;
        }
    };

    $foundId = null;
    $middleware = new SetTenantForJob(app(TenantContext::class));
    $middleware->handle($job, function () use (&$foundId, $branch): string {
        $foundId = Branch::query()->find($branch->id)?->id;

        return 'done';
    });

    expect($foundId)->toBe($branch->id)
        ->and(app(TenantContext::class)->current())->toBeNull()
        ->and(Branch::query()->count())->toBe(0);
})->group('tenant-leakage');
