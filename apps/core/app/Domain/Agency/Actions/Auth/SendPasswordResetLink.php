<?php

namespace App\Domain\Agency\Actions\Auth;

use Illuminate\Support\Facades\Password;

final class SendPasswordResetLink
{
    public function execute(string $email): string
    {
        /** @var string $status */
        $status = Password::broker('users')->sendResetLink([
            'email' => strtolower(trim($email)),
        ]);

        return $status;
    }
}
