<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts platform-admin routes strictly to active PlatformUser accounts.
 * Rejects agency User accounts with 403 and unauthenticated callers with 401.
 */
final class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $platformUser = Auth::guard('platform')->user();
        $user = $platformUser ?? Auth::guard('sanctum')->user() ?? Auth::guard('web')->user();

        if ($user === null) {
            abort(Response::HTTP_UNAUTHORIZED, 'Unauthenticated.');
        }

        if (! $user instanceof PlatformUser || ! $user->is_active) {
            abort(Response::HTTP_FORBIDDEN, 'Platform administrator access required.');
        }

        $request->setUserResolver(static fn (): PlatformUser => $user);

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
