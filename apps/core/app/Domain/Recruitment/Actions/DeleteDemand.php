<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Demand;

final class DeleteDemand
{
    public function execute(Demand $demand): void
    {
        $demand->delete();
    }
}
