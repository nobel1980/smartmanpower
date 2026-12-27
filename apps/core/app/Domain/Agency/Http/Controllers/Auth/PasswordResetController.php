<?php

namespace App\Domain\Agency\Http\Controllers\Auth;

use App\Domain\Agency\Actions\Auth\ResetUserPassword;
use App\Domain\Agency\Actions\Auth\SendPasswordResetLink;
use App\Domain\Agency\Http\Requests\Auth\ForgotPasswordRequest;
use App\Domain\Agency\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

final class PasswordResetController extends Controller
{
    public function forgot(ForgotPasswordRequest $request, SendPasswordResetLink $sendLink): JsonResponse
    {
        $sendLink->execute((string) $request->validated('email'));

        // Always return a generic message to avoid leaking whether an email exists.
        return response()->json([
            'message' => 'If an account matches that email address, a password reset link has been sent.',
        ]);
    }

    public function reset(ResetPasswordRequest $request, ResetUserPassword $resetPassword): JsonResponse
    {
        $resetPassword->execute(
            (string) $request->validated('token'),
            (string) $request->validated('email'),
            (string) $request->validated('password'),
        );

        return response()->json([
            'message' => 'Your password has been reset.',
        ]);
    }
}
