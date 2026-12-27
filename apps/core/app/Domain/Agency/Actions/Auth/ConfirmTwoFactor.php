<?php

namespace App\Domain\Agency\Actions\Auth;

use App\Domain\Agency\Services\TwoFactorService;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class ConfirmTwoFactor
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /**
     * @throws ValidationException
     */
    public function execute(User $user, string $code): void
    {
        if ($user->two_factor_secret === null) {
            throw ValidationException::withMessages([
                'code' => ['Two-factor authentication has not been enabled.'],
            ]);
        }

        if (! $this->twoFactor->verifyCode($user->two_factor_secret, $code)) {
            throw ValidationException::withMessages([
                'code' => ['The provided two-factor authentication code is invalid.'],
            ]);
        }

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
        ])->save();
    }
}
