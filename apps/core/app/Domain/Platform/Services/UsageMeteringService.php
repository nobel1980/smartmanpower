<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Exceptions\QuotaExceededException;
use App\Domain\Platform\Models\AiQuotaPolicy;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\UsageEvent;
use App\Domain\Platform\Models\UsageMeter;
use App\Domain\Platform\Support\UsageMeterCatalog;
use App\Support\Features\FeatureGate;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class UsageMeteringService
{
    public function __construct(
        private readonly FeatureGate $featureGate,
    ) {}

    /**
     * @return array{
     *     feature_key: string,
     *     enabled: bool,
     *     monthly_limit: int|null,
     *     hard_cap: bool,
     *     overage_unit_price: numeric-string,
     *     currency: string,
     *     warn_threshold_pct: int
     * }
     */
    public function resolveEffectivePolicy(Tenant $tenant, string $meterKey): array
    {
        if (! in_array($meterKey, UsageMeterCatalog::all(), true)) {
            throw new InvalidArgumentException("Unknown usage meter key: {$meterKey}");
        }

        $featureKey = UsageMeterCatalog::featureFor($meterKey);
        $enabled = $this->featureGate->enabled($featureKey, $tenant);

        /** @var AiQuotaPolicy|null $policy */
        $policy = AiQuotaPolicy::query()
            ->where('tenant_id', $tenant->id)
            ->where('meter_key', $meterKey)
            ->first();

        $monthlyLimit = $policy !== null && $policy->monthly_limit !== null
            ? $policy->monthly_limit
            : $this->featureGate->limit($featureKey, $tenant);

        $rawPrice = $policy !== null ? $policy->overage_unit_price : '0';
        /** @var numeric-string $priceStr */
        $priceStr = is_numeric($rawPrice) ? (string) $rawPrice : '0';

        return [
            'feature_key' => $featureKey,
            'enabled' => $enabled,
            'monthly_limit' => $monthlyLimit,
            'hard_cap' => $policy !== null ? $policy->hard_cap : true,
            'overage_unit_price' => bcadd($priceStr, '0', 4),
            'currency' => $policy !== null ? $policy->currency : 'BDT',
            'warn_threshold_pct' => $policy !== null ? $policy->warn_threshold_pct : 80,
        ];
    }

    /**
     * Enforces plan entitlement and hard-cap monthly quota without recording usage.
     *
     * @return array{
     *     meter_key: string,
     *     period_month: string,
     *     used_units: int,
     *     quota_limit: int|null,
     *     remaining_units: int|null,
     *     hard_cap: bool,
     *     warning_reached: bool
     * }
     */
    public function checkQuota(
        Tenant $tenant,
        string $meterKey,
        int $requestedUnits = 1,
        ?string $periodMonth = null,
    ): array {
        $period = $periodMonth !== null && trim($periodMonth) !== ''
            ? trim($periodMonth)
            : now()->format('Y-m');

        $policy = $this->resolveEffectivePolicy($tenant, $meterKey);

        if (! $policy['enabled']) {
            throw new HttpException(
                Response::HTTP_FORBIDDEN,
                "Plan entitlement [{$policy['feature_key']}] is not active for this agency."
            );
        }

        /** @var UsageMeter|null $meter */
        $meter = UsageMeter::query()
            ->where('tenant_id', $tenant->id)
            ->where('meter_key', $meterKey)
            ->where('period_month', $period)
            ->first();

        $used = $meter !== null ? $meter->used_units : 0;
        $limit = $policy['monthly_limit'];

        if ($limit !== null && $policy['hard_cap'] && ($used + $requestedUnits) > $limit) {
            throw new QuotaExceededException(
                "Monthly quota exceeded for {$meterKey} ({$used}/{$limit})."
            );
        }

        $remaining = $limit !== null ? max(0, $limit - $used) : null;
        $warningReached = $limit !== null && $limit > 0 && (($used * 100) / $limit) >= $policy['warn_threshold_pct'];

        return [
            'meter_key' => $meterKey,
            'period_month' => $period,
            'used_units' => $used,
            'quota_limit' => $limit,
            'remaining_units' => $remaining,
            'hard_cap' => $policy['hard_cap'],
            'warning_reached' => $warningReached,
        ];
    }

    /**
     * Atomically checks quota, deduplicates on idempotency_key, appends UsageEvent,
     * and updates monthly UsageMeter totals and overage count.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        Tenant $tenant,
        string $meterKey,
        int $units,
        ?string $idempotencyKey = null,
        array $metadata = [],
        ?string $periodMonth = null,
    ): UsageMeter {
        if ($units <= 0) {
            throw new InvalidArgumentException('Recorded usage units must be greater than zero.');
        }

        $period = $periodMonth !== null && trim($periodMonth) !== ''
            ? trim($periodMonth)
            : now()->format('Y-m');

        $cleanKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : null;

        return DB::transaction(function () use ($tenant, $meterKey, $units, $cleanKey, $metadata, $period): UsageMeter {
            if ($cleanKey !== null) {
                $existingEvent = UsageEvent::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('idempotency_key', $cleanKey)
                    ->first();

                if ($existingEvent !== null) {
                    /** @var UsageMeter $existingMeter */
                    $existingMeter = UsageMeter::query()->firstOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'meter_key' => $existingEvent->meter_key,
                            'period_month' => $existingEvent->period_month,
                        ],
                        [
                            'used_units' => 0,
                            'quota_limit' => null,
                            'overage_units' => 0,
                        ]
                    );

                    return $existingMeter;
                }
            }

            $policy = $this->resolveEffectivePolicy($tenant, $meterKey);

            if (! $policy['enabled']) {
                throw new HttpException(
                    Response::HTTP_FORBIDDEN,
                    "Plan entitlement [{$policy['feature_key']}] is not active for this agency."
                );
            }

            /** @var UsageMeter|null $meter */
            $meter = UsageMeter::query()
                ->where('tenant_id', $tenant->id)
                ->where('meter_key', $meterKey)
                ->where('period_month', $period)
                ->lockForUpdate()
                ->first();

            $currentUsed = $meter !== null ? $meter->used_units : 0;
            $limit = $policy['monthly_limit'];

            if ($limit !== null && $policy['hard_cap'] && ($currentUsed + $units) > $limit) {
                throw new QuotaExceededException(
                    "Monthly quota exceeded for {$meterKey} ({$currentUsed}/{$limit})."
                );
            }

            $now = now();

            UsageEvent::query()->create([
                'tenant_id' => $tenant->id,
                'meter_key' => $meterKey,
                'period_month' => $period,
                'units' => $units,
                'idempotency_key' => $cleanKey,
                'metadata' => $metadata,
                'recorded_at' => $now,
                'created_at' => $now,
            ]);

            $newUsed = $currentUsed + $units;
            $overage = $limit !== null ? max(0, $newUsed - $limit) : 0;

            if ($meter === null) {
                /** @var UsageMeter $meter */
                $meter = UsageMeter::query()->create([
                    'tenant_id' => $tenant->id,
                    'meter_key' => $meterKey,
                    'period_month' => $period,
                    'used_units' => $newUsed,
                    'quota_limit' => $limit,
                    'overage_units' => $overage,
                    'last_recorded_at' => $now,
                ]);
            } else {
                $meter->update([
                    'used_units' => $newUsed,
                    'quota_limit' => $limit,
                    'overage_units' => $overage,
                    'last_recorded_at' => $now,
                ]);
            }

            return $meter;
        });
    }

    /**
     * @return list<array{
     *     meter_key: string,
     *     label: string,
     *     feature_key: string,
     *     period_month: string,
     *     enabled: bool,
     *     used_units: int,
     *     quota_limit: int|null,
     *     overage_units: int,
     *     hard_cap: bool,
     *     overage_unit_price: numeric-string,
     *     currency: string,
     *     warn_threshold_pct: int,
     *     utilization_pct: int,
     *     warning_reached: bool
     * }>
     */
    public function summaryForTenant(Tenant $tenant, ?string $periodMonth = null): array
    {
        $period = $periodMonth !== null && trim($periodMonth) !== ''
            ? trim($periodMonth)
            : now()->format('Y-m');

        $meters = UsageMeter::query()
            ->where('tenant_id', $tenant->id)
            ->where('period_month', $period)
            ->get()
            ->keyBy('meter_key');

        $summary = [];
        foreach (UsageMeterCatalog::all() as $meterKey) {
            $policy = $this->resolveEffectivePolicy($tenant, $meterKey);
            /** @var UsageMeter|null $meter */
            $meter = $meters->get($meterKey);
            $used = $meter !== null ? $meter->used_units : 0;
            $limit = $policy['monthly_limit'];
            $overage = $meter !== null ? $meter->overage_units : ($limit !== null ? max(0, $used - $limit) : 0);
            $utilPct = $limit !== null && $limit > 0 ? (int) min(100, round(($used * 100) / $limit)) : 0;

            $summary[] = [
                'meter_key' => $meterKey,
                'label' => UsageMeterCatalog::labelFor($meterKey),
                'feature_key' => $policy['feature_key'],
                'period_month' => $period,
                'enabled' => $policy['enabled'],
                'used_units' => $used,
                'quota_limit' => $limit,
                'overage_units' => $overage,
                'hard_cap' => $policy['hard_cap'],
                'overage_unit_price' => $policy['overage_unit_price'],
                'currency' => $policy['currency'],
                'warn_threshold_pct' => $policy['warn_threshold_pct'],
                'utilization_pct' => $utilPct,
                'warning_reached' => $limit !== null && $limit > 0 && $utilPct >= $policy['warn_threshold_pct'],
            ];
        }

        return $summary;
    }
}
