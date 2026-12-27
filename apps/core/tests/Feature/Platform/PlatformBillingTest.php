<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Platform\Actions\SeedDefaultPlans;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformInvoice;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\UsageMeter;
use App\Domain\Platform\Support\FeatureCatalog;
use App\Domain\Platform\Support\UsageMeterCatalog;
use App\Models\User;
use App\Support\Features\FeatureGate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function makePlatformOwner(): PlatformUser
{
    return PlatformUser::query()->create([
        'name' => 'Billing Owner',
        'email' => 'billing-owner@smartmanpower.test',
        'password' => 'password',
        'is_active' => true,
    ]);
}

function makeSubTenant(string $slug, string $planCode): Tenant
{
    app(SeedDefaultPlans::class)->execute();
    $tenant = Tenant::factory()->create(['slug' => $slug, 'status' => Tenant::STATUS_ACTIVE]);
    $plan = Plan::query()->where('code', $planCode)->firstOrFail();

    Subscription::query()->create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plan->id,
        'status' => Subscription::STATUS_ACTIVE,
        'starts_at' => now(),
    ]);

    return $tenant;
}

it('calculates subscription plus usage overage invoices separately from the tenant ledger', function (): void {
    $owner = makePlatformOwner();
    $growthTenant = makeSubTenant('bill-growth', 'growth');

    Sanctum::actingAs($owner, ['*'], 'platform');

    // Soft cap: limit 10, overage 12.5000 BDT/unit
    putJson("http://smartmanpower.test/api/v1/platform/tenants/{$growthTenant->id}/quota-policies", [
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'monthly_limit' => 10,
        'hard_cap' => false,
        'overage_unit_price' => '12.5000',
        'currency' => 'BDT',
        'warn_threshold_pct' => 80,
    ])->assertCreated();

    // Record 14 units -> 4 overage units
    postJson('http://smartmanpower.test/api/v1/platform/usage/record', [
        'tenant_id' => $growthTenant->id,
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'units' => 14,
        'period_month' => '2026-12',
        'idempotency_key' => 'ocr-batch-14',
    ])->assertCreated()
        ->assertJsonPath('data.used_units', 14)
        ->assertJsonPath('data.overage_units', 4);

    // Generate invoice: 14999.0000 + (4 * 12.5000) = 15049.0000
    $invId = postJson('http://smartmanpower.test/api/v1/platform/invoices/generate', [
        'tenant_id' => $growthTenant->id,
        'period_month' => '2026-12',
    ])->assertCreated()
        ->assertJsonPath('data.total_amount', '15049.0000')
        ->assertJsonPath('data.status', PlatformInvoice::STATUS_DRAFT)
        ->json('data.id');

    // Idempotent re-generation returns same invoice ID
    $dupId = postJson('http://smartmanpower.test/api/v1/platform/invoices/generate', [
        'tenant_id' => $growthTenant->id,
        'period_month' => '2026-12',
    ])->assertCreated()->json('data.id');
    expect($dupId)->toBe($invId);

    // Issue -> Pay -> Block voiding a paid invoice
    postJson("http://smartmanpower.test/api/v1/platform/invoices/{$invId}/issue")
        ->assertOk()
        ->assertJsonPath('data.status', PlatformInvoice::STATUS_ISSUED);

    postJson("http://smartmanpower.test/api/v1/platform/invoices/{$invId}/pay", [
        'payment_method' => 'bank_transfer',
        'payment_reference' => 'TRX-9988',
    ])->assertOk()
        ->assertJsonPath('data.status', PlatformInvoice::STATUS_PAID);

    postJson("http://smartmanpower.test/api/v1/platform/invoices/{$invId}/void")
        ->assertUnprocessable();

    // Confirm ZERO tenant ledger entries were created
    $tenantJeCount = app(TenantContext::class)->runAs($growthTenant, fn (): int => JournalEntry::query()->count());
    expect($tenantJeCount)->toBe(0);

    // Artisan batch command runs cleanly and idempotently
    expect(Artisan::call('platform:generate-invoices', ['--month' => '2026-12']))->toBe(0);
    expect(PlatformInvoice::query()->where('tenant_id', $growthTenant->id)->count())->toBe(1);
});

it('enforces idempotency, hard-cap quotas, and plan status gates on usage metering', function (): void {
    $owner = makePlatformOwner();
    $starterTenant = makeSubTenant('bill-starter', 'starter');
    $growthTenant = makeSubTenant('bill-cap', 'growth');

    Sanctum::actingAs($owner, ['*'], 'platform');

    // Starter plan does not include ai.ocr -> 403
    postJson('http://smartmanpower.test/api/v1/platform/usage/record', [
        'tenant_id' => $starterTenant->id,
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'units' => 1,
        'period_month' => '2026-12',
    ])->assertForbidden();

    // Growth plan with hard cap = 5
    putJson("http://smartmanpower.test/api/v1/platform/tenants/{$growthTenant->id}/quota-policies", [
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'monthly_limit' => 5,
        'hard_cap' => true,
        'overage_unit_price' => '0.0000',
    ])->assertCreated();

    postJson('http://smartmanpower.test/api/v1/platform/usage/record', [
        'tenant_id' => $growthTenant->id,
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'units' => 3,
        'period_month' => '2026-12',
        'idempotency_key' => 'idem-ocr-1',
    ])->assertCreated();

    // Duplicate idempotency key does NOT double-count
    postJson('http://smartmanpower.test/api/v1/platform/usage/record', [
        'tenant_id' => $growthTenant->id,
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'units' => 3,
        'period_month' => '2026-12',
        'idempotency_key' => 'idem-ocr-1',
    ])->assertCreated()
        ->assertJsonPath('data.used_units', 3);

    postJson('http://smartmanpower.test/api/v1/platform/usage/record', [
        'tenant_id' => $growthTenant->id,
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'units' => 2,
        'period_month' => '2026-12',
    ])->assertCreated()
        ->assertJsonPath('data.used_units', 5);

    // 1 more exceeds hard cap -> 429
    postJson('http://smartmanpower.test/api/v1/platform/usage/record', [
        'tenant_id' => $growthTenant->id,
        'meter_key' => UsageMeterCatalog::METER_AI_OCR,
        'units' => 1,
        'period_month' => '2026-12',
    ])->assertStatus(429);

    expect(UsageMeter::query()->where('tenant_id', $growthTenant->id)->value('used_units'))->toBe(5);

    // Mark subscription past_due -> FeatureGate disables ai.ocr immediately
    patchJson("http://smartmanpower.test/api/v1/platform/tenants/{$growthTenant->id}/subscription", [
        'plan_code' => 'growth',
        'status' => Subscription::STATUS_PAST_DUE,
    ])->assertOk();

    expect(app(FeatureGate::class)->enabled(FeatureCatalog::AI_OCR, $growthTenant))->toBeFalse();
});

it('isolates platform billing endpoints from agency staff and scopes billing summary per tenant', function (): void {
    $owner = makePlatformOwner();
    $tenantA = makeSubTenant('bill-iso-a', 'growth');
    $tenantB = makeSubTenant('bill-iso-b', 'enterprise');

    app(SeedTenantRoles::class)->execute($tenantA);
    app(SeedTenantRoles::class)->execute($tenantB);

    $adminA = app(TenantContext::class)->runAs($tenantA, function () use ($tenantA): User {
        $u = User::factory()->create(['tenant_id' => $tenantA->id]);
        $u->assignRole(RoleCatalog::AGENCY_ADMIN);

        return $u;
    });
    $recruiterA = app(TenantContext::class)->runAs($tenantA, function () use ($tenantA): User {
        $u = User::factory()->create(['tenant_id' => $tenantA->id]);
        $u->assignRole(RoleCatalog::RECRUITER);

        return $u;
    });

    // Platform owner creates a DRAFT invoice for A and an ISSUED invoice for B
    Sanctum::actingAs($owner, ['*'], 'platform');
    postJson('http://smartmanpower.test/api/v1/platform/invoices/generate', [
        'tenant_id' => $tenantA->id,
        'period_month' => '2026-12',
    ])->assertCreated();

    $invB = postJson('http://smartmanpower.test/api/v1/platform/invoices/generate', [
        'tenant_id' => $tenantB->id,
        'period_month' => '2026-12',
    ])->assertCreated()->json('data.id');
    postJson("http://smartmanpower.test/api/v1/platform/invoices/{$invB}/issue")->assertOk();

    // Switch to Agency Admin A
    app('auth')->forgetGuards();
    Sanctum::actingAs($adminA);

    // Agency staff CANNOT access platform billing admin routes
    getJson('http://smartmanpower.test/api/v1/platform/invoices')->assertForbidden();
    getJson('http://smartmanpower.test/api/v1/platform/usage')->assertForbidden();
    patchJson("http://smartmanpower.test/api/v1/platform/tenants/{$tenantA->id}/subscription", [
        'plan_code' => 'enterprise',
        'status' => 'active',
    ])->assertForbidden();

    // Tenant A billing summary hides draft invoice AND never leaks Tenant B's invoice
    $summary = getJson("http://{$tenantA->slug}.smartmanpower.test/api/v1/billing/summary")
        ->assertOk()
        ->json('data');
    expect($summary['subscription']['plan']['code'])->toBe('growth')
        ->and($summary['invoices'])->toBeEmpty();

    // Recruiter lacking settings.view -> 403
    Sanctum::actingAs($recruiterA);
    getJson("http://{$tenantA->slug}.smartmanpower.test/api/v1/billing/summary")->assertForbidden();
})->group('tenant-leakage');
