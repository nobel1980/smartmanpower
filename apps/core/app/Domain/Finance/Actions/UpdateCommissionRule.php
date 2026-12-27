<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\CommissionRule;
use App\Models\User;
use App\Support\Audit\AuditLogger;

final class UpdateCommissionRule
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     name?: string,
     *     priority?: int,
     *     is_active?: bool,
     *     trigger_stage_code?: string|null
     * }  $data
     */
    public function execute(CommissionRule $rule, array $data, ?User $actor = null): CommissionRule
    {
        $before = $rule->only(['name', 'priority', 'is_active', 'trigger_stage_code']);
        $updates = [];

        if (array_key_exists('name', $data)) {
            $updates['name'] = trim($data['name']);
        }
        if (array_key_exists('priority', $data)) {
            $updates['priority'] = $data['priority'];
        }
        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = $data['is_active'];
        }
        if (array_key_exists('trigger_stage_code', $data)) {
            $updates['trigger_stage_code'] = $data['trigger_stage_code'] !== null && trim($data['trigger_stage_code']) !== ''
                ? trim($data['trigger_stage_code'])
                : null;
        }

        if ($updates !== []) {
            $rule->fill($updates);
            $rule->save();

            $this->auditLogger->record(
                'commission_rule_updated',
                $rule,
                $before,
                $rule->only(['name', 'priority', 'is_active', 'trigger_stage_code']),
                $actor
            );
        }

        return $rule->load(['subAgent', 'demand']);
    }
}
