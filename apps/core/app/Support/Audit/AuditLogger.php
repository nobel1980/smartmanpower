<?php

namespace App\Support\Audit;

use App\Support\Http\RequestContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes immutable, tenant-isolated audit records with redacted diffs and request context.
 */
final class AuditLogger
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RequestContext $requestContext,
        private readonly AuditRedactor $redactor,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  list<string>  $extraRedact
     */
    public function record(
        string $event,
        ?Model $auditable = null,
        ?array $before = null,
        ?array $after = null,
        ?Model $actor = null,
        array $extraRedact = [],
    ): ?AuditLog {
        $tenantId = $this->resolveTenantId($auditable);

        if ($tenantId === null) {
            return null;
        }

        $resolvedActor = $this->resolveActor($actor);

        /** @var AuditLog $log */
        $log = AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'event' => $event,
            'auditable_type' => $auditable !== null ? $auditable->getMorphClass() : null,
            'auditable_id' => $this->extractUuidKey($auditable),
            'actor_type' => $resolvedActor !== null ? $resolvedActor->getMorphClass() : null,
            'actor_id' => $this->extractUuidKey($resolvedActor),
            'before' => $this->redactor->redact($before, $extraRedact),
            'after' => $this->redactor->redact($after, $extraRedact),
            'ip_address' => $this->requestContext->ipAddress(),
            'user_agent' => $this->requestContext->userAgent(),
            'request_id' => $this->requestContext->requestId(),
        ]);

        return $log;
    }

    public function recordViewed(Model $auditable, ?Model $actor = null): ?AuditLog
    {
        return $this->record('viewed', $auditable, null, null, $actor);
    }

    private function resolveTenantId(?Model $auditable): ?string
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId !== null) {
            return $tenantId;
        }

        $modelTenantId = $auditable?->getAttribute('tenant_id');

        return is_string($modelTenantId) && Str::isUuid($modelTenantId) ? $modelTenantId : null;
    }

    private function resolveActor(?Model $actor): ?Model
    {
        if ($actor !== null) {
            return $actor;
        }

        foreach (['sanctum', 'web', 'platform'] as $guard) {
            $user = Auth::guard($guard)->user();

            if ($user instanceof Model) {
                return $user;
            }
        }

        return null;
    }

    private function extractUuidKey(?Model $model): ?string
    {
        if ($model === null) {
            return null;
        }

        $key = $model->getKey();

        return is_string($key) && Str::isUuid($key) ? $key : null;
    }
}
