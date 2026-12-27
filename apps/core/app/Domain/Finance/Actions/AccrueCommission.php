<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\CommissionRule;
use App\Domain\Finance\Services\CurrencyConverter;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\AccountCatalog;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\SubAgent;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class AccrueCommission
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LedgerService $ledgerService,
        private readonly CurrencyConverter $converter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     sub_agent_id: string,
     *     candidate_id: string,
     *     application_id?: string|null,
     *     commission_rule_id?: string|null,
     *     stage_code?: string|null,
     *     entry_date: string,
     *     amount?: string|null,
     *     base_amount?: string|null,
     *     currency?: string|null,
     *     notes?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): Commission
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('AccrueCommission requires an active tenant context.');
        }

        $subAgent = SubAgent::query()->where('tenant_id', $tenantId)->find($data['sub_agent_id']);
        if ($subAgent === null) {
            throw ValidationException::withMessages([
                'sub_agent_id' => ['Sub-agent was not found for this agency.'],
            ]);
        }

        $candidate = Candidate::query()->where('tenant_id', $tenantId)->find($data['candidate_id']);
        if ($candidate === null) {
            throw ValidationException::withMessages([
                'candidate_id' => ['Candidate was not found for this agency.'],
            ]);
        }

        $applicationId = isset($data['application_id']) && $data['application_id'] !== '' ? $data['application_id'] : null;
        if ($applicationId !== null) {
            $appExists = Application::query()
                ->where('tenant_id', $tenantId)
                ->where('candidate_id', $candidate->id)
                ->where('id', $applicationId)
                ->exists();

            if (! $appExists) {
                throw ValidationException::withMessages([
                    'application_id' => ['Application does not belong to the selected candidate.'],
                ]);
            }
        }

        $rule = null;
        if (isset($data['commission_rule_id']) && $data['commission_rule_id'] !== '') {
            $rule = CommissionRule::query()->where('tenant_id', $tenantId)->find($data['commission_rule_id']);
            if ($rule === null) {
                throw ValidationException::withMessages([
                    'commission_rule_id' => ['Commission rule was not found for this agency.'],
                ]);
            }
        }

        $stageCode = isset($data['stage_code']) && trim($data['stage_code']) !== '' ? trim($data['stage_code']) : null;

        if ($applicationId !== null && $rule !== null && $stageCode !== null) {
            $duplicate = Commission::query()
                ->where('tenant_id', $tenantId)
                ->where('application_id', $applicationId)
                ->where('commission_rule_id', $rule->id)
                ->where('stage_code', $stageCode)
                ->where('status', '!=', Commission::STATUS_REVERSED)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'commission' => ["Commission for rule {$rule->name} at stage {$stageCode} has already been accrued."],
                ]);
            }
        }

        $currency = isset($data['currency']) && trim($data['currency']) !== ''
            ? strtoupper(trim($data['currency']))
            : ($rule !== null ? $rule->currency : 'BDT');

        if (isset($data['amount']) && trim($data['amount']) !== '') {
            $amount = $this->converter->normalizeMoney($data['amount'], 'amount');
        } elseif ($rule !== null) {
            $amount = $this->computeFromRule($tenantId, $rule, $candidate->id, $applicationId, $data['base_amount'] ?? null);
        } else {
            throw ValidationException::withMessages([
                'amount' => ['Provide either an explicit commission amount or a commission_rule_id.'],
            ]);
        }

        if (bccomp($amount, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Commission amount must be greater than zero.'],
            ]);
        }

        /** @var Account|null $expenseAccount */
        $expenseAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_COMMISSION_EXPENSE)->first();
        /** @var Account|null $payableAccount */
        $payableAccount = Account::query()->where('tenant_id', $tenantId)->where('code', AccountCatalog::CODE_SUB_AGENT_PAYABLES)->first();

        if ($expenseAccount === null || $payableAccount === null) {
            throw ValidationException::withMessages([
                'accounts' => ['Default accounts 5000 (Sub-Agent Commission Expense) and 2000 (Sub-Agent Payables) are required.'],
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $subAgent,
            $candidate,
            $applicationId,
            $rule,
            $stageCode,
            $amount,
            $currency,
            $data,
            $expenseAccount,
            $payableAccount,
            $actor,
        ): Commission {
            $code = sprintf('COM-%s-%s', str_replace('-', '', $data['entry_date']), strtoupper(Str::random(5)));

            $entry = $this->ledgerService->post([
                'entry_date' => $data['entry_date'],
                'description' => "Sub-agent commission {$code} ({$subAgent->name} / {$candidate->full_name})",
                'reference_type' => 'commission',
                'lines' => [
                    [
                        'account_id' => $expenseAccount->id,
                        'currency' => $currency,
                        'debit' => $amount,
                        'credit' => '0.0000',
                        'memo' => $code,
                    ],
                    [
                        'account_id' => $payableAccount->id,
                        'currency' => $currency,
                        'debit' => '0.0000',
                        'credit' => $amount,
                        'memo' => $code,
                    ],
                ],
            ], $actor);

            /** @var Commission $commission */
            $commission = Commission::query()->create([
                'tenant_id' => $tenantId,
                'commission_code' => $code,
                'sub_agent_id' => $subAgent->id,
                'candidate_id' => $candidate->id,
                'application_id' => $applicationId,
                'commission_rule_id' => $rule?->id,
                'stage_code' => $stageCode,
                'amount' => $amount,
                'paid_amount' => '0.0000',
                'currency' => $currency,
                'status' => Commission::STATUS_ACCRUED,
                'accrual_journal_entry_id' => $entry->id,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'created_by' => $actor?->id,
            ]);

            $this->auditLogger->record(
                'commission_accrued',
                $commission,
                null,
                [
                    'commission_code' => $code,
                    'sub_agent_id' => $subAgent->id,
                    'candidate_id' => $candidate->id,
                    'amount' => $amount,
                    'currency' => $currency,
                    'stage_code' => $stageCode,
                    'journal_entry_id' => $entry->id,
                ],
                $actor
            );

            return $commission->load(['subAgent', 'candidate', 'rule', 'application']);
        });
    }

    /**
     * @return numeric-string
     *
     * @throws ValidationException
     */
    private function computeFromRule(
        string $tenantId,
        CommissionRule $rule,
        string $candidateId,
        ?string $applicationId,
        ?string $explicitBaseAmount,
    ): string {
        if ($rule->fixed_amount !== null && is_numeric($rule->fixed_amount) && bccomp($rule->fixed_amount, '0', 4) > 0) {
            return bcadd($rule->fixed_amount, '0', 4);
        }

        if ($rule->percent_rate !== null && is_numeric($rule->percent_rate) && bccomp($rule->percent_rate, '0', 4) > 0) {
            if ($explicitBaseAmount !== null && trim($explicitBaseAmount) !== '') {
                $base = $this->converter->normalizeMoney($explicitBaseAmount, 'base_amount');
            } else {
                $recvQuery = CandidateReceivable::query()
                    ->where('tenant_id', $tenantId)
                    ->where('candidate_id', $candidateId)
                    ->where('status', '!=', CandidateReceivable::STATUS_CANCELLED);

                if ($applicationId !== null) {
                    $recvQuery->orderByRaw('CASE WHEN application_id = ? THEN 0 ELSE 1 END', [$applicationId]);
                }

                $receivable = $recvQuery->orderByDesc('created_at')->first();
                if ($receivable === null) {
                    throw ValidationException::withMessages([
                        'base_amount' => ['A base_amount or existing candidate receivable is required to evaluate a percent commission rule.'],
                    ]);
                }
                /** @var numeric-string $recvTotal */
                $recvTotal = is_numeric($receivable->total_amount) ? $receivable->total_amount : '0';
                $base = bcadd($recvTotal, '0', 4);
            }

            $factor = bcdiv(bcadd($rule->percent_rate, '0', 4), '100', 8);

            return $this->converter->convert($base, $factor);
        }

        throw ValidationException::withMessages([
            'commission_rule_id' => ['Commission rule does not specify a valid fixed_amount or percent_rate.'],
        ]);
    }
}
