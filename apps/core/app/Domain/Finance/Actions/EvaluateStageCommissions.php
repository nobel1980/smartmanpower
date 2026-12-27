<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\CommissionRule;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Evaluates active per-stage sub-agent commission rules when an application enters a pipeline stage.
 * Automatically accrues matching commissions once per (application, rule, stage) via AccrueCommission.
 */
final class EvaluateStageCommissions
{
    public function __construct(
        private readonly AccrueCommission $accrueCommission,
    ) {}

    public function execute(Application $application, PipelineStage $toStage, User $actor): void
    {
        $application->loadMissing('candidate');
        $candidate = $application->candidate;

        if ($candidate === null || $candidate->sub_agent_id === null) {
            return;
        }

        $tenantId = $application->tenant_id;

        $hasAccounts = Account::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('code', [AccountCatalog::CODE_COMMISSION_EXPENSE, AccountCatalog::CODE_SUB_AGENT_PAYABLES])
            ->count() === 2;

        if (! $hasAccounts) {
            return;
        }

        $rules = CommissionRule::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('calculation_type', CommissionRule::CALC_PER_STAGE)
            ->where('trigger_stage_code', $toStage->code)
            ->where(function ($q) use ($candidate): void {
                $q->whereNull('sub_agent_id')
                    ->orWhere('sub_agent_id', $candidate->sub_agent_id);
            })
            ->where(function ($q) use ($application): void {
                $q->whereNull('demand_id')
                    ->orWhere('demand_id', $application->demand_id);
            })
            ->orderByRaw('CASE WHEN sub_agent_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN demand_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('priority')
            ->get();

        foreach ($rules as $rule) {
            $alreadyAccrued = Commission::query()
                ->where('tenant_id', $tenantId)
                ->where('application_id', $application->id)
                ->where('commission_rule_id', $rule->id)
                ->where('stage_code', $toStage->code)
                ->where('status', '!=', Commission::STATUS_REVERSED)
                ->exists();

            if ($alreadyAccrued) {
                continue;
            }

            // Skip percent-based per-stage rules silently if the candidate has no receivable yet.
            if ($rule->fixed_amount === null && $rule->percent_rate !== null) {
                $hasReceivable = CandidateReceivable::query()
                    ->where('tenant_id', $tenantId)
                    ->where('candidate_id', $candidate->id)
                    ->where('status', '!=', CandidateReceivable::STATUS_CANCELLED)
                    ->exists();
                if (! $hasReceivable) {
                    continue;
                }
            }

            try {
                $this->accrueCommission->execute([
                    'sub_agent_id' => $candidate->sub_agent_id,
                    'candidate_id' => $candidate->id,
                    'application_id' => $application->id,
                    'commission_rule_id' => $rule->id,
                    'stage_code' => $toStage->code,
                    'entry_date' => now()->toDateString(),
                    'currency' => $rule->currency,
                    'notes' => "Auto-accrued on stage [{$toStage->code}] ({$rule->name})",
                ], $actor);
            } catch (ValidationException) {
                // Do not block pipeline progression if a commission rule lacks prerequisites or hits a locked period.
                continue;
            }
        }
    }
}
