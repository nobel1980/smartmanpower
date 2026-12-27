<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\Candidate;
use App\Models\User;

final class CandidatePolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('candidates.view');
    }

    public function view(mixed $user, Candidate $candidate): bool
    {
        return $user instanceof User
            && $user->tenant_id === $candidate->tenant_id
            && $user->can('candidates.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('candidates.create');
    }

    public function update(mixed $user, Candidate $candidate): bool
    {
        return $user instanceof User
            && $user->tenant_id === $candidate->tenant_id
            && $user->can('candidates.update');
    }

    public function delete(mixed $user, Candidate $candidate): bool
    {
        return $user instanceof User
            && $user->tenant_id === $candidate->tenant_id
            && $user->can('candidates.delete');
    }
}
