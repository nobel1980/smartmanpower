<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\Application;
use App\Models\User;

final class ApplicationPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('pipeline.view');
    }

    public function view(mixed $user, Application $application): bool
    {
        return $user instanceof User
            && $user->tenant_id === $application->tenant_id
            && $user->can('pipeline.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('pipeline.transition');
    }

    public function transition(mixed $user, Application $application): bool
    {
        return $user instanceof User
            && $user->tenant_id === $application->tenant_id
            && $user->can('pipeline.transition');
    }

    public function manageTask(mixed $user, Application $application): bool
    {
        return $this->transition($user, $application);
    }

    public function delete(mixed $user, Application $application): bool
    {
        return $user instanceof User
            && $user->tenant_id === $application->tenant_id
            && $user->can('pipeline.configure');
    }
}
