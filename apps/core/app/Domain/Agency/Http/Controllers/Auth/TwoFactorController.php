<?php

namespace App\Domain\Agency\Http\Controllers\Auth;

use App\Domain\Agency\Actions\Auth\ConfirmTwoFactor;
use App\Domain\Agency\Actions\Auth\DisableTwoFactor;
use App\Domain\Agency\Actions\Auth\EnableTwoFactor;
use App\Domain\Agency\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Domain\Agency\Http\Requests\Auth\DisableTwoFactorRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class TwoFactorController extends Controller
{
    public function enable(Request $request, EnableTwoFactor $enableTwoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $enableTwoFactor->execute($user),
        ]);
    }

    public function confirm(ConfirmTwoFactorRequest $request, ConfirmTwoFactor $confirmTwoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $confirmTwoFactor->execute($user, (string) $request->validated('code'));

        return response()->json([
            'two_factor_enabled' => true,
        ]);
    }

    public function disable(DisableTwoFactorRequest $request, DisableTwoFactor $disableTwoFactor): Response
    {
        /** @var User $user */
        $user = $request->user();
        $disableTwoFactor->execute($user, (string) $request->validated('password'));

        return response()->noContent();
    }
}
