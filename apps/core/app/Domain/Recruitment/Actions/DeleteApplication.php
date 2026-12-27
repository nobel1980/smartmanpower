<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\DemandPosition;
use Illuminate\Support\Facades\DB;

final class DeleteApplication
{
    public function execute(Application $application): void
    {
        DB::transaction(function () use ($application): void {
            $application->loadMissing(['currentStage', 'position']);

            if (
                $application->currentStage !== null
                && $application->currentStage->is_terminal
                && ! $application->currentStage->is_rejection
                && $application->position instanceof DemandPosition
            ) {
                $application->position->update([
                    'filled_quantity' => max(0, $application->position->filled_quantity - 1),
                ]);
            }

            $application->delete();
        });
    }
}
