<?php

namespace App\Domain\Agency\Actions;

use App\Domain\Agency\Models\Branch;

final class UpdateBranch
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(Branch $branch, array $attributes): Branch
    {
        $branch->update($attributes);

        return $branch->refresh();
    }
}
