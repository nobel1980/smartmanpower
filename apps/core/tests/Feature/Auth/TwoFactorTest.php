<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

use function Pest\Laravel\get;
use function Pest\Laravel\withHeader;
use function Pest\Laravel\withHeaders;

it('supports enabling, confirming, challenging with TOTP and one-time recovery codes, and disabling 2FA', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'twofa-co']);
    app(SeedTenantRoles::class)->execute($tenant);

    $user = app(TenantContext::class)->runAs($tenant, function () use ($tenant): User {
        $u = User::factory()->create([
            'tenant_id' => $tenant->id,
            'email' => 'admin@twofa-co.test',
            'password' => Hash::make('strong-pass-123'),
        ]);
        $u->assignRole(RoleCatalog::AGENCY_ADMIN);

        return $u;
    });

    $referer = "http://{$tenant->slug}.smartmanpower.test";
    $google2fa = new Google2FA;

    get("{$referer}/sanctum/csrf-cookie")->assertNoContent();
    $headers = fn (): array => [
        'Referer' => $referer,
        'X-CSRF-TOKEN' => csrf_token(),
    ];

    // 1. Log in normally (2FA not yet enabled).
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'strong-pass-123',
        ])->assertOk()->assertJsonPath('two_factor_required', false);

    // 2. Enable 2FA (returns secret, otpauth URI, and 8 recovery codes).
    $enableResponse = withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor/enable")
        ->assertOk();

    $secret = (string) $enableResponse->json('data.secret');
    /** @var list<string> $recoveryCodes */
    $recoveryCodes = $enableResponse->json('data.recovery_codes');
    expect($secret)->not->toBeEmpty()
        ->and($enableResponse->json('data.otpauth_uri'))->toContain('otpauth://')
        ->and($recoveryCodes)->toHaveCount(8);

    // 3. Confirm with invalid code fails; valid TOTP succeeds.
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor/confirm", ['code' => '000000'])
        ->assertUnprocessable();

    $otp = $google2fa->getCurrentOtp($secret);
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor/confirm", ['code' => $otp])
        ->assertOk()
        ->assertJsonPath('two_factor_enabled', true);

    // 4. Logout and login again -> requires 2FA challenge; /api/v1/me is still 401.
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/logout")->assertNoContent();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'strong-pass-123',
        ])->assertOk()->assertJsonPath('two_factor_required', true);

    withHeader('Referer', $referer)
        ->getJson("{$referer}/api/v1/me")->assertUnauthorized();

    // 5. Invalid challenge code fails; valid TOTP completes login.
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor-challenge", ['code' => '000000'])
        ->assertUnprocessable();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor-challenge", ['code' => $google2fa->getCurrentOtp($secret)])
        ->assertOk()
        ->assertJsonPath('data.user.two_factor_enabled', true);

    withHeader('Referer', $referer)
        ->getJson("{$referer}/api/v1/me")
        ->assertOk()
        ->assertJsonPath('data.user.two_factor_enabled', true);

    // 6. Logout and sign in with a one-time recovery code; reuse must fail.
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/logout")->assertNoContent();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'strong-pass-123',
        ])->assertOk()->assertJsonPath('two_factor_required', true);

    $oneTimeCode = $recoveryCodes[0];
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor-challenge", ['recovery_code' => $oneTimeCode])
        ->assertOk();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/logout")->assertNoContent();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'strong-pass-123',
        ])->assertOk()->assertJsonPath('two_factor_required', true);

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor-challenge", ['recovery_code' => $oneTimeCode])
        ->assertUnprocessable();

    // Complete login with TOTP, then test disable with wrong/right password.
    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/two-factor-challenge", ['code' => $google2fa->getCurrentOtp($secret)])
        ->assertOk();

    withHeaders($headers())
        ->deleteJson("{$referer}/api/v1/auth/two-factor", ['password' => 'wrong'])
        ->assertUnprocessable();

    withHeaders($headers())
        ->deleteJson("{$referer}/api/v1/auth/two-factor", ['password' => 'strong-pass-123'])
        ->assertNoContent();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/logout")->assertNoContent();

    withHeaders($headers())
        ->postJson("{$referer}/api/v1/auth/login", [
            'email' => $user->email,
            'password' => 'strong-pass-123',
        ])->assertOk()->assertJsonPath('two_factor_required', false);
});
