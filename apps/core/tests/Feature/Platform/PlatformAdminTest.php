<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Actions\SeedDefaultPlans;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\FeatureCatalog;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Models\User;
use App\Support\Features\Feature;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeaders;

/**
 * @return array<string, string>
 */
function platformSpaHeaders(): array
{
    $referer = 'http://smartmanpower.test';
    get("{$referer}/sanctum/csrf-cookie")->assertNoContent();

    return [
        'Referer' => $referer,
        'X-CSRF-TOKEN' => (string) csrf_token(),
    ];
}

it('authenticates platform admins via SPA session and rejects agency users', function (): void {
    $owner = PlatformUser::factory()->create([
        'email' => 'owner@smartmanpower.test',
        'password' => Hash::make('owner-pass-123'),
    ]);

    $inactive = PlatformUser::factory()->inactive()->create([
        'email' => 'inactive@smartmanpower.test',
        'password' => Hash::make('owner-pass-123'),
    ]);

    // Unauthenticated -> 401.
    getJson('/api/v1/platform/tenants')->assertUnauthorized();
    getJson('/api/v1/platform/plans')->assertUnauthorized();

    $headers = platformSpaHeaders();

    // Inactive platform admin cannot log in.
    withHeaders($headers)
        ->postJson('http://smartmanpower.test/api/v1/platform/auth/login', [
            'email' => $inactive->email,
            'password' => 'owner-pass-123',
        ])->assertUnprocessable();

    // Active platform admin logs in, hits /me, and logs out.
    withHeaders($headers)
        ->postJson('http://smartmanpower.test/api/v1/platform/auth/login', [
            'email' => $owner->email,
            'password' => 'owner-pass-123',
        ])
        ->assertOk()
        ->assertJsonPath('data.email', $owner->email);

    withHeaders(['Referer' => 'http://smartmanpower.test'])
        ->getJson('http://smartmanpower.test/api/v1/platform/me')
        ->assertOk()
        ->assertJsonPath('data.id', $owner->id);

    withHeaders(['Referer' => 'http://smartmanpower.test', 'X-CSRF-TOKEN' => (string) csrf_token()])
        ->postJson('http://smartmanpower.test/api/v1/platform/auth/logout')
        ->assertNoContent();

    getJson('/api/v1/platform/me')->assertUnauthorized();

    // Agency User cannot access platform endpoints -> 403.
    $tenant = Tenant::factory()->create(['slug' => 'agency-no-platform']);
    app(SeedTenantRoles::class)->execute($tenant);
    $agencyAdmin = app(TenantContext::class)->runAs($tenant, function () use ($tenant): User {
        $u = User::factory()->create(['tenant_id' => $tenant->id]);
        $u->assignRole(RoleCatalog::AGENCY_ADMIN);

        return $u;
    });

    Auth::forgetGuards();
    Sanctum::actingAs($agencyAdmin);
    getJson('/api/v1/platform/tenants')->assertForbidden();
    getJson('/api/v1/platform/plans')->assertForbidden();

    // Inactive platform user with token/actingAs -> 403.
    Sanctum::actingAs($inactive);
    getJson('/api/v1/platform/tenants')->assertForbidden();
})->group('tenant-leakage');

it('manages plans with NUMERIC(18,4) pricing and feature entitlements', function (): void {
    $owner = PlatformUser::factory()->create();
    Sanctum::actingAs($owner);

    $createResponse = postJson('/api/v1/platform/plans', [
        'code' => 'pro-plus',
        'name' => 'Pro Plus',
        'description' => 'Custom agency tier',
        'monthly_price' => '24999.5000',
        'currency' => 'BDT',
        'sort_order' => 10,
        'features' => [
            ['feature_key' => FeatureCatalog::CORE_ERP, 'enabled' => true, 'limit_value' => null],
            ['feature_key' => FeatureCatalog::AI_OCR, 'enabled' => true, 'limit_value' => 1000],
        ],
    ])->assertCreated();

    $planId = (string) $createResponse->json('data.id');
    expect($createResponse->json('data.monthly_price'))->toBe('24999.5000');

    patchJson("/api/v1/platform/plans/{$planId}", [
        'name' => 'Pro Plus v2',
        'monthly_price' => '29999.7500',
        'features' => [
            ['feature_key' => FeatureCatalog::AI_OCR, 'enabled' => true, 'limit_value' => 2500],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Pro Plus v2')
        ->assertJsonPath('data.monthly_price', '29999.7500');

    getJson('/api/v1/platform/plans')
        ->assertOk()
        ->assertJsonFragment(['code' => 'pro-plus']);
});

it('onboards an agency atomically with subscription, roles, HQ branch, default pipeline, and working admin login', function (): void {
    app(SeedDefaultPlans::class)->execute();
    $owner = PlatformUser::factory()->create();
    Sanctum::actingAs($owner);

    $response = postJson('/api/v1/platform/tenants', [
        'name' => 'Gamma Overseas',
        'slug' => 'gamma',
        'plan_code' => 'growth',
        'admin_name' => 'Gamma Admin',
        'admin_email' => 'admin@gamma.test',
        'admin_password' => 'GammaPass123!',
        'hq_branch_name' => 'Gamma Dhaka HQ',
        'hq_branch_code' => 'DHK-G',
        'hq_branch_city' => 'Dhaka',
    ])->assertCreated();

    $tenantId = (string) $response->json('data.id');
    /** @var array<string, bool> $features */
    $features = $response->json('data.features');
    expect($response->json('data.slug'))->toBe('gamma')
        ->and($response->json('data.subscription.plan.code'))->toBe('growth')
        ->and($features['ai.ocr'] ?? null)->toBeTrue()
        ->and($features['ai.matching'] ?? null)->toBeFalse();

    /** @var Tenant $tenant */
    $tenant = Tenant::query()->findOrFail($tenantId);

    app(TenantContext::class)->runAs($tenant, function (): void {
        expect(Branch::query()->where('code', 'DHK-G')->exists())->toBeTrue();
        $pipeline = PipelineDefinition::query()->where('is_default', true)->first();
        expect($pipeline)->not->toBeNull()
            ->and(PipelineStage::query()->where('pipeline_definition_id', $pipeline?->id)->count())->toBe(10);
    });

    // Newly onboarded Agency Admin can immediately sign in on their subdomain and see features.
    Auth::forgetGuards();
    $host = 'http://gamma.smartmanpower.test';
    get("{$host}/sanctum/csrf-cookie")->assertNoContent();
    $meResponse = withHeaders(['Referer' => $host, 'X-CSRF-TOKEN' => (string) csrf_token()])
        ->postJson("{$host}/api/v1/auth/login", [
            'email' => 'admin@gamma.test',
            'password' => 'GammaPass123!',
        ])
        ->assertOk()
        ->assertJsonPath('data.tenant.slug', 'gamma')
        ->assertJsonPath('data.roles', [RoleCatalog::AGENCY_ADMIN]);

    expect($meResponse->json('data.features')['ai.ocr'] ?? null)->toBeTrue()
        ->and($meResponse->json('data.features')['whatsapp.agent'] ?? null)->toBeFalse();

    // Platform owner suspends the tenant -> FeatureGate fails closed and tenant requests return 404.
    withHeaders(['Referer' => $host, 'X-CSRF-TOKEN' => (string) csrf_token()])
        ->postJson("{$host}/api/v1/auth/logout")->assertNoContent();

    Auth::forgetGuards();
    Sanctum::actingAs($owner);
    withHeaders(['X-CSRF-TOKEN' => (string) csrf_token()])
        ->patchJson("/api/v1/platform/tenants/{$tenantId}", [
            'status' => Tenant::STATUS_SUSPENDED,
        ])->assertOk()->assertJsonPath('data.status', Tenant::STATUS_SUSPENDED);

    $tenant->refresh();
    expect(Feature::enabled(FeatureCatalog::CORE_ERP, $tenant))->toBeFalse();
    withHeaders(['Referer' => $host, 'X-CSRF-TOKEN' => (string) csrf_token()])
        ->postJson("{$host}/api/v1/auth/login", [
            'email' => 'admin@gamma.test',
            'password' => 'GammaPass123!',
        ])->assertNotFound();
});

it('isolates pipeline_definitions and pipeline_stages across tenants via raw SQL', function (): void {
    app(SeedDefaultPlans::class)->execute();
    $owner = PlatformUser::factory()->create();
    Sanctum::actingAs($owner);

    $tenantAId = (string) postJson('/api/v1/platform/tenants', [
        'name' => 'Pipe Alpha',
        'slug' => 'pipe-a',
        'plan_code' => 'starter',
        'admin_name' => 'A Admin',
        'admin_email' => 'a@pipe.test',
        'admin_password' => 'StrongPass123!',
    ])->assertCreated()->json('data.id');

    $tenantBId = (string) postJson('/api/v1/platform/tenants', [
        'name' => 'Pipe Beta',
        'slug' => 'pipe-b',
        'plan_code' => 'starter',
        'admin_name' => 'B Admin',
        'admin_email' => 'b@pipe.test',
        'admin_password' => 'StrongPass123!',
    ])->assertCreated()->json('data.id');

    $leakCheck = DB::connection('pgsql')->transaction(function () use ($tenantAId, $tenantBId): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantBId]);

        return [
            'foreign_defs' => DB::connection('pgsql')->select('SELECT id FROM pipeline_definitions WHERE tenant_id = ?', [$tenantAId]),
            'foreign_stages' => DB::connection('pgsql')->select('SELECT id FROM pipeline_stages WHERE tenant_id = ?', [$tenantAId]),
            'own_defs' => count(DB::connection('pgsql')->select('SELECT id FROM pipeline_definitions')),
            'own_stages' => count(DB::connection('pgsql')->select('SELECT id FROM pipeline_stages')),
        ];
    });

    expect($leakCheck['foreign_defs'])->toBeEmpty()
        ->and($leakCheck['foreign_stages'])->toBeEmpty()
        ->and($leakCheck['own_defs'])->toBe(1)
        ->and($leakCheck['own_stages'])->toBe(10);

    // Unset context fails closed.
    expect(DB::connection('pgsql')->select('SELECT id FROM pipeline_definitions'))->toBeEmpty()
        ->and(DB::connection('pgsql')->select('SELECT id FROM pipeline_stages'))->toBeEmpty();
})->group('tenant-leakage');
