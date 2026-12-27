<?php

namespace App\Domain\Agency\Actions;

use App\Domain\Agency\Models\Branch;

final class DeleteBranch
{
    public function execute(Branch $branch): void
    {
        $branch->delete();
    }
}
