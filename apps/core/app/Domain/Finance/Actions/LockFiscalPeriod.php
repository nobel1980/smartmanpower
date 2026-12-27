<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\FiscalPeriod;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

final class LockFiscalPeriod
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(FiscalPeriod $period, ?string $reason, User $actor): FiscalPeriod
    {
        if ($period->isLocked()) {
            throw ValidationException::withMessages([
                'period' => ["Fiscal period {$period->name} is already locked."],
            ]);
        }

        $trimmedReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        $period->fill([
            'status' => FiscalPeriod::STATUS_LOCKED,
            'locked_by' => $actor->id,
            'locked_at' => now(),
            'lock_reason' => $trimmedReason,
        ]);
        $period->save();

        $this->auditLogger->record(
            'fiscal_period_locked',
            $period,
            ['status' => FiscalPeriod::STATUS_OPEN],
            [
                'status' => FiscalPeriod::STATUS_LOCKED,
                'name' => $period->name,
                'reason' => $trimmedReason,
            ],
            $actor
        );

        return $period->load('lockedBy');
    }
}
