<?php

namespace App\Domain\Agency\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

final class LogoutController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            /** @var PersonalAccessToken|TransientToken|null $token */
            $token = $user->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }
        }

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        // Clear cached guard instances (important for long-lived workers and multi-request tests).
        Auth::forgetGuards();

        return response()->noContent();
    }
}
