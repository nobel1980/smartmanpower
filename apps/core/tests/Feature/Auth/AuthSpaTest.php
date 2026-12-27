<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\get;
use function Pest\Laravel\withHeader;
use function Pest\Laravel\withHeaders;

function spaHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

/**
 * Mirrors a browser SPA: fetches /sanctum/csrf-cookie and returns the Referer + X-CSRF-TOKEN headers.
 *
 * @return array<string, string>
 */
function spaHeaders(string $referer): array
{
    get("{$referer}/sanctum/csrf-cookie")->assertNoContent();

    return [
        'Referer' => $referer,
        'X-CSRF-TOKEN' => (string) csrf_token(),
    ];
}

it('logs in via Sanctum SPA session cookie, returns /api/v1/me without secrets, and logs out', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Alpha Agency', 'slug' => 'spa-alpha']);
    app(SeedTenantRoles::class)->execute($tenant);

    $user = app(TenantContext::class)->runAs($tenant, function () use ($tenant): User {
        $u = User::factory()->create([
            'tenant_id' => $tenant->id,
            'email' => 'admin@spa-alpha.test',
            'password' => Hash::make('secret-pass-123'),
        ]);
        $u->assignRole(RoleCatalog::AGENCY_ADMIN);

        return $u;
    });

    $referer = spaHost($tenant->slug);
    $headers = spaHeaders($referer);

    // Invalid credentials return 422.
    withHeaders($headers)
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable();

    // Valid login sets session and returns profile.
    $loginResponse = withHeaders($headers)
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'secret-pass-123',
        ])
        ->assertOk()
        ->assertJsonPath('two_factor_required', false)
        ->assertJsonPath('data.user.email', $user->email)
        ->assertJsonPath('data.user.two_factor_enabled', false)
        ->assertJsonPath('data.tenant.id', $tenant->id)
        ->assertJsonPath('data.roles', [RoleCatalog::AGENCY_ADMIN]);

    $expectedCapabilities = RoleCatalog::allPermissions();
    sort($expectedCapabilities);
    expect($loginResponse->json('data.capabilities'))->toBe($expectedCapabilities);

    // Subsequent /api/v1/me works purely from the session cookie (no Sanctum::actingAs).
    $meResponse = withHeader('Referer', $referer)
        ->getJson("{$referer}/api/v1/me")
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.tenant.slug', $tenant->slug);

    expect($meResponse->json('data.user'))
        ->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes', 'password']);

    // Logout clears session.
    withHeaders(['Referer' => $referer, 'X-CSRF-TOKEN' => csrf_token()])
        ->postJson("{$referer}/api/v1/auth/logout")
        ->assertNoContent();

    withHeader('Referer', $referer)
        ->getJson("{$referer}/api/v1/me")
        ->assertUnauthorized();
});

it('resets password and isolates password reset tokens across tenants with identical emails', function (): void {
    Notification::fake();

    $tenantA = Tenant::factory()->create(['slug' => 'reset-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'reset-b']);
    $context = app(TenantContext::class);
    $sharedEmail = 'shared@agency.test';

    $userA = $context->runAs($tenantA, fn (): User => User::factory()->create([
        'tenant_id' => $tenantA->id,
        'email' => $sharedEmail,
        'password' => Hash::make('old-password-a'),
    ]));

    $userB = $context->runAs($tenantB, fn (): User => User::factory()->create([
        'tenant_id' => $tenantB->id,
        'email' => $sharedEmail,
        'password' => Hash::make('old-password-b'),
    ]));

    // Request reset for Tenant A.
    $hostA = spaHost($tenantA->slug);
    $headersA = spaHeaders($hostA);
    withHeaders($headersA)
        ->postJson("{$hostA}/api/v1/auth/forgot-password", ['email' => $sharedEmail])
        ->assertOk();

    $capturedToken = '';
    Notification::assertSentTo($userA, ResetPassword::class, function (ResetPassword $notification) use (&$capturedToken): bool {
        $capturedToken = $notification->token;

        return true;
    });
    Notification::assertNotSentTo($userB, ResetPassword::class);

    // Tenant B sees ZERO password_reset_tokens rows via raw SQL.
    $visibleTokensForB = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        return DB::connection('pgsql')->select('SELECT email FROM password_reset_tokens');
    });
    expect($visibleTokensForB)->toBeEmpty();

    // Tenant A's reset token cannot reset Tenant B's password.
    $hostB = spaHost($tenantB->slug);
    $headersB = ['Referer' => $hostB, 'X-CSRF-TOKEN' => csrf_token()];
    withHeaders($headersB)
        ->postJson("{$hostB}/api/v1/auth/reset-password", [
            'token' => $capturedToken,
            'email' => $sharedEmail,
            'password' => 'hijacked-pass-123',
            'password_confirmation' => 'hijacked-pass-123',
        ])->assertUnprocessable();

    // Tenant A's reset token succeeds for Tenant A.
    withHeaders($headersA)
        ->postJson("{$hostA}/api/v1/auth/reset-password", [
            'token' => $capturedToken,
            'email' => $sharedEmail,
            'password' => 'new-password-a-123',
            'password_confirmation' => 'new-password-a-123',
        ])->assertOk();

    // Login works with new password on Tenant A.
    withHeaders($headersA)
        ->postJson("{$hostA}/api/v1/auth/login", [
            'email' => $sharedEmail,
            'password' => 'new-password-a-123',
        ])->assertOk();

    // Log out from Tenant A before hitting Tenant B.
    withHeaders(['Referer' => $hostA, 'X-CSRF-TOKEN' => (string) csrf_token()])
        ->postJson("{$hostA}/api/v1/auth/logout")
        ->assertNoContent();

    $headersB = spaHeaders($hostB);
    withHeaders($headersB)
        ->postJson("{$hostB}/api/v1/auth/login", [
            'email' => $sharedEmail,
            'password' => 'old-password-b',
        ])->assertOk();
})->group('tenant-leakage');
