<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First phase of tenant resolution (runs BEFORE Authenticate).
 *
 * When a tenant subdomain is present on the host, resolves the active tenant and
 * opens the RLS-scoped DB transaction immediately so session/token lookups on the
 * RLS-protected `users` table succeed. When no subdomain is present, passes through
 * so Authenticate can return 401 or EnsureTenantContext can resolve from the user.
 */
final class ResolveTenantFromSubdomain
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $this->extractSubdomain($request->getHost());

        if ($slug === null) {
            /** @var Response $response */
            $response = $next($request);

            return $response;
        }

        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null || ! $tenant->isActive()) {
            abort(Response::HTTP_NOT_FOUND, 'Tenant not found.');
        }

        /** @var Response $response */
        $response = $this->tenantContext->runAs($tenant, fn (): mixed => $next($request));

        return $response;
    }

    private function extractSubdomain(string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));
        $centralDomain = config('tenancy.central_domain');

        if (! is_string($centralDomain) || $centralDomain === '') {
            return null;
        }

        $centralDomain = strtolower($centralDomain);

        if ($host === $centralDomain || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $suffix = '.'.$centralDomain;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        if ($subdomain === '' || str_contains($subdomain, '.')) {
            return null;
        }

        $reserved = config('tenancy.reserved_subdomains', []);

        if (is_array($reserved) && in_array($subdomain, $reserved, true)) {
            return null;
        }

        return $subdomain;
    }
}
