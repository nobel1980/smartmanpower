<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\Employer;
use App\Models\User;

final class EmployerPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('demands.view');
    }

    public function view(mixed $user, Employer $employer): bool
    {
        return $user instanceof User
            && $user->tenant_id === $employer->tenant_id
            && $user->can('demands.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('demands.manage');
    }

    public function update(mixed $user, Employer $employer): bool
    {
        return $user instanceof User
            && $user->tenant_id === $employer->tenant_id
            && $user->can('demands.manage');
    }

    public function delete(mixed $user, Employer $employer): bool
    {
        return $user instanceof User
            && $user->tenant_id === $employer->tenant_id
            && $user->can('demands.manage');
    }
}
