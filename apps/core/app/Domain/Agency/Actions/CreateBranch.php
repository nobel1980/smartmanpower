<?php

namespace App\Domain\Agency\Actions;

use App\Domain\Agency\Models\Branch;

final class CreateBranch
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(array $attributes): Branch
    {
        return Branch::query()->create($attributes);
    }
}
