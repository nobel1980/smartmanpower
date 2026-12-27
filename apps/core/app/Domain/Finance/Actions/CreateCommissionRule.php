<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\CommissionRule;
use App\Domain\Finance\Services\CurrencyConverter;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreateCommissionRule
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CurrencyConverter $converter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     sub_agent_id?: string|null,
     *     demand_id?: string|null,
     *     calculation_type: string,
     *     fixed_amount?: string|null,
     *     percent_rate?: string|null,
     *     currency: string,
     *     trigger_stage_code?: string|null,
     *     priority?: int,
     *     is_active?: bool
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): CommissionRule
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('CreateCommissionRule requires an active tenant context.');
        }

        $subAgentId = isset($data['sub_agent_id']) && $data['sub_agent_id'] !== '' ? $data['sub_agent_id'] : null;
        if ($subAgentId !== null && ! SubAgent::query()->where('tenant_id', $tenantId)->where('id', $subAgentId)->exists()) {
            throw ValidationException::withMessages([
                'sub_agent_id' => ['Sub-agent was not found for this agency.'],
            ]);
        }

        $demandId = isset($data['demand_id']) && $data['demand_id'] !== '' ? $data['demand_id'] : null;
        if ($demandId !== null && ! Demand::query()->where('tenant_id', $tenantId)->where('id', $demandId)->exists()) {
            throw ValidationException::withMessages([
                'demand_id' => ['Demand was not found for this agency.'],
            ]);
        }

        $calcType = $data['calculation_type'];
        $fixedAmount = isset($data['fixed_amount']) && trim($data['fixed_amount']) !== ''
            ? $this->converter->normalizeMoney($data['fixed_amount'], 'fixed_amount')
            : null;
        $percentRate = isset($data['percent_rate']) && trim($data['percent_rate']) !== ''
            ? $this->converter->normalizeMoney($data['percent_rate'], 'percent_rate')
            : null;
        $triggerStage = isset($data['trigger_stage_code']) && trim($data['trigger_stage_code']) !== ''
            ? trim($data['trigger_stage_code'])
            : null;

        if ($calcType === CommissionRule::CALC_FIXED && ($fixedAmount === null || bccomp($fixedAmount, '0.0000', 4) <= 0)) {
            throw ValidationException::withMessages([
                'fixed_amount' => ['Fixed commission rules require a positive fixed_amount.'],
            ]);
        }

        if ($calcType === CommissionRule::CALC_PERCENT && ($percentRate === null || bccomp($percentRate, '0.0000', 4) <= 0 || bccomp($percentRate, '100.0000', 4) > 0)) {
            throw ValidationException::withMessages([
                'percent_rate' => ['Percent commission rules require a percent_rate between 0.0001 and 100.'],
            ]);
        }

        if ($calcType === CommissionRule::CALC_PER_STAGE) {
            if ($triggerStage === null) {
                throw ValidationException::withMessages([
                    'trigger_stage_code' => ['Per-stage commission rules require a trigger_stage_code.'],
                ]);
            }
            $hasFixed = $fixedAmount !== null && bccomp($fixedAmount, '0.0000', 4) > 0;
            $hasPercent = $percentRate !== null && bccomp($percentRate, '0.0000', 4) > 0 && bccomp($percentRate, '100.0000', 4) <= 0;
            if (! $hasFixed && ! $hasPercent) {
                throw ValidationException::withMessages([
                    'fixed_amount' => ['Per-stage rules require either a positive fixed_amount or a percent_rate.'],
                ]);
            }
        }

        /** @var CommissionRule $rule */
        $rule = CommissionRule::query()->create([
            'tenant_id' => $tenantId,
            'name' => trim($data['name']),
            'sub_agent_id' => $subAgentId,
            'demand_id' => $demandId,
            'calculation_type' => $calcType,
            'fixed_amount' => $fixedAmount,
            'percent_rate' => $percentRate,
            'currency' => strtoupper(trim($data['currency'])),
            'trigger_stage_code' => $triggerStage,
            'priority' => $data['priority'] ?? 100,
            'is_active' => $data['is_active'] ?? true,
            'created_by' => $actor?->id,
        ]);

        $this->auditLogger->record(
            'commission_rule_created',
            $rule,
            null,
            [
                'name' => $rule->name,
                'calculation_type' => $rule->calculation_type,
                'currency' => $rule->currency,
                'trigger_stage_code' => $rule->trigger_stage_code,
            ],
            $actor
        );

        return $rule->load(['subAgent', 'demand']);
    }
}
