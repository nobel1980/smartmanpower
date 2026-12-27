<?php

namespace App\Domain\Recruitment\Policies;

use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Models\User;

final class PipelineDefinitionPolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('pipeline.view');
    }

    public function view(mixed $user, PipelineDefinition $pipeline): bool
    {
        return $user instanceof User
            && $user->tenant_id === $pipeline->tenant_id
            && $user->can('pipeline.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('pipeline.configure');
    }

    public function update(mixed $user, PipelineDefinition $pipeline): bool
    {
        return $user instanceof User
            && $user->tenant_id === $pipeline->tenant_id
            && $user->can('pipeline.configure');
    }
}
