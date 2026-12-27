<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Demand;
use App\Models\User;
use App\Support\Audit\AuditLogger;

final class UpdateDemandStatus
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function execute(Demand $demand, string $status, ?User $actor = null): Demand
    {
        $previousStatus = $demand->status;

        if ($previousStatus === $status) {
            return $demand->loadMissing(['employer.contacts', 'branch', 'positions', 'demandLetterFile']);
        }

        $demand->update([
            'status' => $status,
            'status_changed_at' => now(),
        ]);

        $this->auditLogger->record(
            event: 'status_changed',
            auditable: $demand,
            before: ['status' => $previousStatus],
            after: ['status' => $status],
            actor: $actor,
        );

        return $demand->fresh(['employer.contacts', 'branch', 'positions', 'demandLetterFile']) ?? $demand;
    }
}
