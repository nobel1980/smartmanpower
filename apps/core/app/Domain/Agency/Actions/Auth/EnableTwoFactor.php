<?php

namespace App\Domain\Agency\Actions\Auth;

use App\Domain\Agency\Services\TwoFactorService;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

final class EnableTwoFactor
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return array{secret: string, otpauth_uri: string, recovery_codes: list<string>}
     */
    public function execute(User $user): array
    {
        $secret = $this->twoFactor->generateSecret();
        $recoveryCodes = $this->twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => null,
        ])->save();

        $currentTenant = $this->tenantContext->current();
        $issuer = $currentTenant !== null ? $currentTenant->name : (string) config('app.name', 'SmartManpower');

        return [
            'secret' => $secret,
            'otpauth_uri' => $this->twoFactor->provisioningUri($issuer, $user->email, $secret),
            'recovery_codes' => $recoveryCodes,
        ];
    }
}
