<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\FiscalPeriod;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreateFiscalPeriod
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, start_date: string, end_date: string}  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): FiscalPeriod
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('CreateFiscalPeriod requires an active tenant context.');
        }

        $name = trim($data['name']);
        $startDate = $data['start_date'];
        $endDate = $data['end_date'];

        if (FiscalPeriod::query()->where('tenant_id', $tenantId)->where('name', $name)->exists()) {
            throw ValidationException::withMessages([
                'name' => ["Fiscal period {$name} already exists."],
            ]);
        }

        $overlap = FiscalPeriod::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages([
                'start_date' => ["Date range overlaps existing fiscal period {$overlap->name}."],
            ]);
        }

        /** @var FiscalPeriod $period */
        $period = FiscalPeriod::query()->create([
            'tenant_id' => $tenantId,
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => FiscalPeriod::STATUS_OPEN,
        ]);

        $this->auditLogger->record(
            'fiscal_period_created',
            $period,
            null,
            [
                'name' => $period->name,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => $period->status,
            ],
            $actor
        );

        return $period;
    }
}
