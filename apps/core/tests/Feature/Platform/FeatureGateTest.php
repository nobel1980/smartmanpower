<?php

use App\Domain\Platform\Actions\OnboardAgency;
use App\Domain\Platform\Actions\SeedDefaultPlans;
use App\Domain\Platform\Models\FeatureFlag;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\FeatureCatalog;
use App\Models\User;
use App\Support\Features\Feature;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

it('evaluates plan entitlements, per-tenant overrides, global kill-switch, and feature middleware', function (): void {
    app(SeedDefaultPlans::class)->execute();
    $onboard = app(OnboardAgency::class);

    $starterTenant = $onboard->execute([
        'name' => 'Starter Co',
        'slug' => 'fg-starter',
        'plan_code' => 'starter',
        'admin_name' => 'Starter Admin',
        'admin_email' => 'admin@fg-starter.test',
        'admin_password' => 'StrongPass123!',
    ]);

    $growthTenant = $onboard->execute([
        'name' => 'Growth Co',
        'slug' => 'fg-growth',
        'plan_code' => 'growth',
        'admin_name' => 'Growth Admin',
        'admin_email' => 'admin@fg-growth.test',
        'admin_password' => 'StrongPass123!',
    ]);

    // 1. Plan defaults.
    expect(Feature::enabled(FeatureCatalog::AI_OCR, $starterTenant))->toBeFalse()
        ->and(Feature::limit(FeatureCatalog::AI_OCR, $starterTenant))->toBeNull()
        ->and(Feature::enabled(FeatureCatalog::AI_OCR, $growthTenant))->toBeTrue()
        ->and(Feature::limit(FeatureCatalog::AI_OCR, $growthTenant))->toBe(500);

    // 2. Per-tenant override via platform API enables ai.ocr ONLY for starterTenant.
    $owner = PlatformUser::factory()->create();
    Sanctum::actingAs($owner);

    putJson("/api/v1/platform/tenants/{$starterTenant->id}/feature-flags", [
        'feature_key' => FeatureCatalog::AI_OCR,
        'enabled' => true,
        'limit_value' => 100,
    ])->assertOk();

    expect(Feature::enabled(FeatureCatalog::AI_OCR, $starterTenant))->toBeTrue()
        ->and(Feature::limit(FeatureCatalog::AI_OCR, $starterTenant))->toBe(100)
        ->and(Feature::enabled(FeatureCatalog::AI_OCR, $growthTenant))->toBeTrue()
        ->and(Feature::limit(FeatureCatalog::AI_OCR, $growthTenant))->toBe(500);

    // 3. Clearing override reverts starterTenant back to plan default (false).
    putJson("/api/v1/platform/tenants/{$starterTenant->id}/feature-flags", [
        'feature_key' => FeatureCatalog::AI_OCR,
        'enabled' => null,
    ])->assertOk();

    expect(Feature::enabled(FeatureCatalog::AI_OCR, $starterTenant))->toBeFalse();

    // 4. Global kill-switch disables ai.ocr on growthTenant (plan-enabled).
    FeatureFlag::query()->create([
        'tenant_id' => null,
        'feature_key' => FeatureCatalog::AI_OCR,
        'enabled' => false,
    ]);

    expect(Feature::enabled(FeatureCatalog::AI_OCR, $growthTenant))->toBeFalse();

    // Per-tenant explicit override still wins over global kill-switch.
    putJson("/api/v1/platform/tenants/{$starterTenant->id}/feature-flags", [
        'feature_key' => FeatureCatalog::AI_OCR,
        'enabled' => true,
        'limit_value' => 50,
    ])->assertOk();

    expect(Feature::enabled(FeatureCatalog::AI_OCR, $starterTenant))->toBeTrue()
        ->and(Feature::enabled(FeatureCatalog::AI_OCR, $growthTenant))->toBeFalse();

    // 5. EnsureFeatureEnabled middleware enforces 403 vs 200.
    Route::middleware(['api', 'tenant', 'auth:sanctum', 'feature:ai.ocr'])
        ->get('/api/v1/_test/ocr-ping', fn () => response()->json(['ok' => true]));

    $starterUser = app(TenantContext::class)->runAs(
        $starterTenant,
        fn (): User => User::query()->where('email', 'admin@fg-starter.test')->firstOrFail()
    );
    $growthUser = app(TenantContext::class)->runAs(
        $growthTenant,
        fn (): User => User::query()->where('email', 'admin@fg-growth.test')->firstOrFail()
    );

    Sanctum::actingAs($growthUser);
    getJson('http://fg-growth.smartmanpower.test/api/v1/_test/ocr-ping')->assertForbidden();

    Sanctum::actingAs($starterUser);
    getJson('http://fg-starter.smartmanpower.test/api/v1/_test/ocr-ping')
        ->assertOk()
        ->assertExactJson(['ok' => true]);
})->group('tenant-leakage');
