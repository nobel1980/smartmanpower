<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\FiscalPeriod;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

final class UnlockFiscalPeriod
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(FiscalPeriod $period, string $reason, User $actor): FiscalPeriod
    {
        if (! $period->isLocked()) {
            throw ValidationException::withMessages([
                'period' => ["Fiscal period {$period->name} is already open."],
            ]);
        }

        $trimmedReason = trim($reason);

        $before = [
            'status' => $period->status,
            'lock_reason' => $period->lock_reason,
        ];

        $period->fill([
            'status' => FiscalPeriod::STATUS_OPEN,
            'locked_by' => null,
            'locked_at' => null,
            'lock_reason' => null,
        ]);
        $period->save();

        $this->auditLogger->record(
            'fiscal_period_unlocked',
            $period,
            $before,
            [
                'status' => FiscalPeriod::STATUS_OPEN,
                'name' => $period->name,
                'reason' => $trimmedReason,
            ],
            $actor
        );

        return $period->load('lockedBy');
    }
}
