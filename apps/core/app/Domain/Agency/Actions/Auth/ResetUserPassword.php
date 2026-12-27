<?php

namespace App\Domain\Agency\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ResetUserPassword
{
    /**
     * @throws ValidationException
     */
    public function execute(string $token, string $email, string $password): void
    {
        /** @var string $status */
        $status = Password::broker('users')->reset(
            [
                'token' => $token,
                'email' => strtolower(trim($email)),
                'password' => $password,
                'password_confirmation' => $password,
            ],
            function (User $user, string $newPassword): void {
                $user->forceFill([
                    'password' => $newPassword,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }
    }
}
