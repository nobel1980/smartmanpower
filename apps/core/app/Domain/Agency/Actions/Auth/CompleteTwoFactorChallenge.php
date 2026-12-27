<?php

namespace App\Domain\Agency\Actions\Auth;

use App\Domain\Agency\Services\TwoFactorService;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class CompleteTwoFactorChallenge
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $user, ?string $code, ?string $recoveryCode): User
    {
        if (! $user->hasConfirmedTwoFactor() || $user->two_factor_secret === null) {
            throw ValidationException::withMessages([
                'code' => ['Two-factor authentication is not enabled for this account.'],
            ]);
        }

        if ($recoveryCode !== null && $recoveryCode !== '') {
            $codes = $user->two_factor_recovery_codes ?? [];
            $normalized = strtolower(trim($recoveryCode));

            foreach ($codes as $index => $stored) {
                if (hash_equals(strtolower($stored), $normalized)) {
                    unset($codes[$index]);
                    $user->forceFill([
                        'two_factor_recovery_codes' => array_values($codes),
                    ])->save();

                    return $user;
                }
            }

            throw ValidationException::withMessages([
                'recovery_code' => ['The provided recovery code is invalid.'],
            ]);
        }

        if ($code === null || $code === '' || ! $this->twoFactor->verifyCode($user->two_factor_secret, $code)) {
            throw ValidationException::withMessages([
                'code' => ['The provided two-factor authentication code is invalid.'],
            ]);
        }

        return $user;
    }
}
