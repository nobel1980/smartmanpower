<?php

namespace App\Domain\Agency\Http\Controllers;

use App\Domain\Agency\Http\Requests\ListAuditLogsRequest;
use App\Domain\Agency\Http\Resources\AuditLogResource;
use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLog;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class AuditLogController extends Controller
{
    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AuditLog::class);

        $filters = $request->validated();
        $query = AuditLog::query();

        foreach (['event', 'auditable_type', 'auditable_id', 'actor_id', 'request_id'] as $field) {
            if (isset($filters[$field]) && is_string($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 25;

        return AuditLogResource::collection(
            $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function show(AuditLog $auditLog): AuditLogResource
    {
        Gate::authorize('view', $auditLog);

        return new AuditLogResource($auditLog);
    }
}
