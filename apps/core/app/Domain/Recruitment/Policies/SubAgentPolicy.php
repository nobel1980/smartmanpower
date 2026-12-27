<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;

final class SubAgentPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('candidates.view');
    }

    public function view(mixed $user, SubAgent $subAgent): bool
    {
        return $user instanceof User
            && $user->tenant_id === $subAgent->tenant_id
            && $user->can('candidates.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('candidates.create');
    }

    public function update(mixed $user, SubAgent $subAgent): bool
    {
        return $user instanceof User
            && $user->tenant_id === $subAgent->tenant_id
            && $user->can('candidates.create');
    }
}
