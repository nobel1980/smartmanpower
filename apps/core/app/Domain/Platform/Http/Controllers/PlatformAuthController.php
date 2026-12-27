<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Http\Requests\PlatformLoginRequest;
use App\Domain\Platform\Http\Resources\PlatformUserResource;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

final class PlatformAuthController extends Controller
{
    public function login(PlatformLoginRequest $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->validated('email')));
        $password = (string) $request->validated('password');
        $remember = (bool) $request->validated('remember', false);

        /** @var PlatformUser|null $user */
        $user = PlatformUser::query()->where('email', $email)->first();

        if ($user === null || ! $user->is_active || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        Auth::guard('platform')->login($user, $remember);
        $request->session()->regenerate();

        return response()->json([
            'data' => (new PlatformUserResource($user))->resolve($request),
        ]);
    }

    public function me(Request $request): PlatformUserResource
    {
        return new PlatformUserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();

        if ($user instanceof PlatformUser) {
            /** @var PersonalAccessToken|TransientToken|null $token */
            $token = $user->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }
        }

        if (Auth::guard('platform')->check()) {
            Auth::guard('platform')->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::forgetGuards();

        return response()->noContent();
    }
}
