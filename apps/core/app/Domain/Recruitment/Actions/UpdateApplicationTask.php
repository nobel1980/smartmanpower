<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\ApplicationTask;

final class UpdateApplicationTask
{
    public function execute(ApplicationTask $task, string $status): ApplicationTask
    {
        $task->update([
            'status' => $status,
            'completed_at' => $status === ApplicationTask::STATUS_COMPLETED ? now() : null,
        ]);

        return $task->fresh() ?? $task;
    }
}
