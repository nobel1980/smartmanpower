<?php

namespace App\Domain\Agency\Http\Controllers\Auth;

use App\Domain\Agency\Actions\Auth\AttemptLogin;
use App\Domain\Agency\Http\Requests\Auth\LoginRequest;
use App\Domain\Agency\Http\Resources\MeResource;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

final class LoginController extends Controller
{
    public function __invoke(
        LoginRequest $request,
        AttemptLogin $attemptLogin,
        TenantContext $tenantContext,
    ): JsonResponse {
        $result = $attemptLogin->execute(
            (string) $request->validated('email'),
            (string) $request->validated('password'),
        );

        $user = $result['user'];
        $remember = (bool) $request->validated('remember', false);

        if ($result['two_factor_required']) {
            $request->session()->put([
                'two_factor.login_id' => $user->id,
                'two_factor.tenant_id' => $tenantContext->id(),
                'two_factor.remember' => $remember,
                'two_factor.expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]);

            return response()->json([
                'two_factor_required' => true,
            ]);
        }

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return response()->json([
            'two_factor_required' => false,
            'data' => (new MeResource($user))->resolve($request),
        ]);
    }
}
