<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Processing\Models\ProcessingTask;

final class DeleteProcessingTask
{
    public function execute(ProcessingTask $task): void
    {
        $task->delete();
    }
}
