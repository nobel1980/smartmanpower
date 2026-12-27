<?php

namespace App\Domain\Processing\Policies;

use App\Domain\Processing\Models\ProcessingTask;
use App\Models\User;

final class ProcessingTaskPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('processing.view');
    }

    public function view(mixed $user, ProcessingTask $task): bool
    {
        return $user instanceof User
            && $user->tenant_id === $task->tenant_id
            && $user->can('processing.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('processing.manage');
    }

    public function update(mixed $user, ProcessingTask $task): bool
    {
        return $user instanceof User
            && $user->tenant_id === $task->tenant_id
            && $user->can('processing.manage');
    }

    public function delete(mixed $user, ProcessingTask $task): bool
    {
        return $user instanceof User
            && $user->tenant_id === $task->tenant_id
            && $user->can('processing.manage');
    }

    public function manageAttachment(mixed $user, ProcessingTask $task): bool
    {
        return $this->update($user, $task);
    }

    public function downloadAttachment(mixed $user, ProcessingTask $task): bool
    {
        return $this->view($user, $task);
    }

    public function manageRules(mixed $user): bool
    {
        return $user instanceof User && $user->can('processing.manage');
    }
}
