<?php

namespace App\Http\Middleware;

use App\Support\Features\FeatureGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects routes behind a tenant feature entitlement (e.g. middleware('feature:ai.ocr')).
 */
final class EnsureFeatureEnabled
{
    public function __construct(private readonly FeatureGate $featureGate) {}

    public function handle(Request $request, Closure $next, string $featureKey): Response
    {
        if (! $this->featureGate->enabled($featureKey)) {
            abort(Response::HTTP_FORBIDDEN, "Feature [{$featureKey}] is not enabled for this workspace.");
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
