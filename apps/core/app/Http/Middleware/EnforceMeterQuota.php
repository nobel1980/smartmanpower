<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Services\UsageMeteringService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware enforcing plan entitlement and monthly meter quota (e.g. `quota:ai.ocr`).
 */
final class EnforceMeterQuota
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly UsageMeteringService $meteringService,
    ) {}

    public function handle(Request $request, Closure $next, string $meterKey, int $units = 1): Response
    {
        $tenant = $this->tenantContext->current();

        if ($tenant === null) {
            return response()->json(['message' => 'Tenant context is required.'], Response::HTTP_FORBIDDEN);
        }

        $this->meteringService->checkQuota($tenant, $meterKey, max(1, $units));

        return $next($request);
    }
}
