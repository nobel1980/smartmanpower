<?php

namespace App\Domain\Agency\Policies;

use App\Models\User;
use App\Support\Audit\AuditLog;

/**
 * Audit logs are strictly read-only and tenant-isolated.
 */
final class AuditLogPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('audit_logs.view');
    }

    public function view(mixed $user, AuditLog $auditLog): bool
    {
        return $user instanceof User
            && $user->tenant_id === $auditLog->tenant_id
            && $user->can('audit_logs.view');
    }

    public function create(mixed $user): bool
    {
        return false;
    }

    public function update(mixed $user, AuditLog $auditLog): bool
    {
        return false;
    }

    public function delete(mixed $user, AuditLog $auditLog): bool
    {
        return false;
    }
}
