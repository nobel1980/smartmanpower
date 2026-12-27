<?php

namespace App\Domain\Agency\Http\Controllers\Auth;

use App\Domain\Agency\Actions\Auth\CompleteTwoFactorChallenge;
use App\Domain\Agency\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Domain\Agency\Http\Resources\MeResource;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class TwoFactorChallengeController extends Controller
{
    public function __invoke(
        TwoFactorChallengeRequest $request,
        CompleteTwoFactorChallenge $completeChallenge,
        TenantContext $tenantContext,
    ): JsonResponse {
        $session = $request->session();
        $loginId = $session->get('two_factor.login_id');
        $tenantId = $session->get('two_factor.tenant_id');
        $expiresAt = $session->get('two_factor.expires_at');
        $remember = (bool) $session->get('two_factor.remember', false);

        if (
            ! is_string($loginId)
            || ! is_string($tenantId)
            || ! is_int($expiresAt)
            || $tenantId !== $tenantContext->id()
            || now()->getTimestamp() > $expiresAt
        ) {
            $session->forget(['two_factor.login_id', 'two_factor.tenant_id', 'two_factor.remember', 'two_factor.expires_at']);

            throw ValidationException::withMessages([
                'code' => ['Your two-factor authentication session has expired. Please sign in again.'],
            ]);
        }

        $user = User::query()->find($loginId);

        if ($user === null) {
            $session->forget(['two_factor.login_id', 'two_factor.tenant_id', 'two_factor.remember', 'two_factor.expires_at']);

            throw ValidationException::withMessages([
                'code' => ['Your two-factor authentication session is invalid.'],
            ]);
        }

        $code = $request->validated('code');
        $recoveryCode = $request->validated('recovery_code');

        $authenticatedUser = $completeChallenge->execute(
            $user,
            is_string($code) ? $code : null,
            is_string($recoveryCode) ? $recoveryCode : null,
        );

        $session->forget(['two_factor.login_id', 'two_factor.tenant_id', 'two_factor.remember', 'two_factor.expires_at']);
        Auth::guard('web')->login($authenticatedUser, $remember);
        $session->regenerate();

        return response()->json([
            'data' => (new MeResource($authenticatedUser))->resolve($request),
        ]);
    }
}
