<?php

namespace App\Domain\Agency\Policies;

use App\Domain\Agency\Models\Branch;
use App\Models\User;

/**
 * Tenant-isolation and permission policy for branches.
 */
final class BranchPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('branches.view');
    }

    public function view(mixed $user, Branch $branch): bool
    {
        return $user instanceof User
            && $user->tenant_id === $branch->tenant_id
            && $user->can('branches.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('branches.manage');
    }

    public function update(mixed $user, Branch $branch): bool
    {
        return $user instanceof User
            && $user->tenant_id === $branch->tenant_id
            && $user->can('branches.manage');
    }

    public function delete(mixed $user, Branch $branch): bool
    {
        return $user instanceof User
            && $user->tenant_id === $branch->tenant_id
            && $user->can('branches.manage');
    }
}
