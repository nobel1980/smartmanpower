<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Second phase of tenant resolution (runs AFTER Authenticate, BEFORE SubstituteBindings).
 *
 * Ensures an active tenant context exists for the request and that an authenticated
 * user cannot cross into another tenant's subdomain.
 */
final class EnsureTenantContext
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $currentTenant = $this->tenantContext->current();

        if ($currentTenant !== null) {
            if ($user instanceof User && $user->tenant_id !== $currentTenant->id) {
                abort(Response::HTTP_FORBIDDEN, 'Tenant mismatch.');
            }

            /** @var Response $response */
            $response = $next($request);

            return $response;
        }

        if ($user instanceof User) {
            $tenant = Tenant::query()->find($user->tenant_id);

            if ($tenant === null || ! $tenant->isActive()) {
                abort(Response::HTTP_NOT_FOUND, 'Tenant not found.');
            }

            /** @var Response $response */
            $response = $this->tenantContext->runAs($tenant, fn (): mixed => $next($request));

            return $response;
        }

        abort(Response::HTTP_NOT_FOUND, 'Tenant not found.');
    }
}
