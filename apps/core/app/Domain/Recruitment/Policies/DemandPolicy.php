<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\Demand;
use App\Models\User;

final class DemandPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('demands.view');
    }

    public function view(mixed $user, Demand $demand): bool
    {
        return $user instanceof User
            && $user->tenant_id === $demand->tenant_id
            && $user->can('demands.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('demands.manage');
    }

    public function update(mixed $user, Demand $demand): bool
    {
        return $user instanceof User
            && $user->tenant_id === $demand->tenant_id
            && $user->can('demands.manage');
    }

    public function updateStatus(mixed $user, Demand $demand): bool
    {
        return $this->update($user, $demand);
    }

    public function uploadLetter(mixed $user, Demand $demand): bool
    {
        return $this->update($user, $demand);
    }

    public function downloadLetter(mixed $user, Demand $demand): bool
    {
        return $this->view($user, $demand);
    }

    public function delete(mixed $user, Demand $demand): bool
    {
        return $user instanceof User
            && $user->tenant_id === $demand->tenant_id
            && $user->can('demands.manage');
    }
}
