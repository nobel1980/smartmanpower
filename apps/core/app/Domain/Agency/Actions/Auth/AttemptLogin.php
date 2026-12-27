<?php

namespace App\Domain\Agency\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AttemptLogin
{
    /**
     * @return array{user: User, two_factor_required: bool}
     *
     * @throws ValidationException
     */
    public function execute(string $email, string $password): array
    {
        $user = User::query()->where('email', strtolower(trim($email)))->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        return [
            'user' => $user,
            'two_factor_required' => $user->hasConfirmedTwoFactor(),
        ];
    }
}
