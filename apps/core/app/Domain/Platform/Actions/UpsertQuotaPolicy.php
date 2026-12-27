<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\AiQuotaPolicy;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\UsageMeter;
use Illuminate\Validation\ValidationException;

final class UpsertQuotaPolicy
{
    /**
     * @param  array{
     *     meter_key: string,
     *     monthly_limit?: int|null,
     *     hard_cap?: bool,
     *     overage_unit_price?: string|null,
     *     currency?: string|null,
     *     warn_threshold_pct?: int
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(Tenant $tenant, array $data): AiQuotaPolicy
    {
        $rawPrice = isset($data['overage_unit_price']) && trim($data['overage_unit_price']) !== ''
            ? trim($data['overage_unit_price'])
            : '0.0000';

        if (preg_match('/^\d+(\.\d{1,4})?$/', $rawPrice) !== 1) {
            throw ValidationException::withMessages([
                'overage_unit_price' => ['Overage unit price must be a non-negative decimal with up to 4 decimal places.'],
            ]);
        }

        /** @var numeric-string $rawPrice */
        $price = bcadd($rawPrice, '0', 4);
        $currency = isset($data['currency']) && trim($data['currency']) !== ''
            ? strtoupper(trim($data['currency']))
            : 'BDT';
        $monthlyLimit = array_key_exists('monthly_limit', $data) ? $data['monthly_limit'] : null;

        /** @var AiQuotaPolicy $policy */
        $policy = AiQuotaPolicy::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'meter_key' => $data['meter_key'],
            ],
            [
                'monthly_limit' => $monthlyLimit,
                'hard_cap' => $data['hard_cap'] ?? true,
                'overage_unit_price' => $price,
                'currency' => $currency,
                'warn_threshold_pct' => $data['warn_threshold_pct'] ?? 80,
            ]
        );

        // Keep current month's usage meter limit synchronized.
        $currentMeter = UsageMeter::query()
            ->where('tenant_id', $tenant->id)
            ->where('meter_key', $data['meter_key'])
            ->where('period_month', now()->format('Y-m'))
            ->first();

        if ($currentMeter !== null) {
            $currentMeter->update([
                'quota_limit' => $monthlyLimit,
                'overage_units' => $monthlyLimit !== null ? max(0, $currentMeter->used_units - $monthlyLimit) : 0,
            ]);
        }

        return $policy;
    }
}
