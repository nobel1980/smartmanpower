<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\AiQuotaPolicy;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformInvoice;
use App\Domain\Platform\Models\PlatformInvoiceLine;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\UsageMeter;
use App\Domain\Platform\Support\UsageMeterCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Generates a monthly platform subscription invoice (base plan + metered AI/WhatsApp overages).
 * Strictly separate from tenant double-entry accounting (never creates tenant journal_entries).
 */
final class GeneratePlatformInvoice
{
    /**
     * @throws ValidationException
     */
    public function execute(
        Tenant $tenant,
        string $periodMonth,
        string $taxAmount = '0.0000',
        int $dueDays = 14,
        ?string $notes = null,
        ?PlatformUser $actor = null,
    ): PlatformInvoice {
        $cleanMonth = trim($periodMonth);
        if (preg_match('/^\d{4}-\d{2}$/', $cleanMonth) !== 1) {
            throw ValidationException::withMessages([
                'period_month' => ['Billing period month must be formatted as YYYY-MM.'],
            ]);
        }

        $periodStart = Carbon::createFromFormat('Y-m-d', "{$cleanMonth}-01");
        if (! $periodStart instanceof Carbon) {
            throw ValidationException::withMessages([
                'period_month' => ['Invalid billing period month.'],
            ]);
        }
        $periodStart = $periodStart->startOfDay();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $existing = PlatformInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->whereDate('billing_period_start', $periodStart->toDateString())
            ->whereDate('billing_period_end', $periodEnd->toDateString())
            ->where('status', '!=', PlatformInvoice::STATUS_VOID)
            ->first();

        if ($existing !== null) {
            return $existing->load(['tenant', 'subscription.plan', 'lines']);
        }

        /** @var Subscription|null $subscription */
        $subscription = Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->latest('starts_at')
            ->with('plan')
            ->first();

        if ($subscription === null || $subscription->plan === null) {
            throw ValidationException::withMessages([
                'tenant_id' => ['Agency does not have an assigned subscription plan.'],
            ]);
        }

        /** @var Plan $plan */
        $plan = $subscription->plan;
        $taxStr = trim($taxAmount);
        if (preg_match('/^\d+(\.\d{1,4})?$/', $taxStr) !== 1) {
            throw ValidationException::withMessages([
                'tax_amount' => ['Tax amount must be a non-negative decimal with up to 4 decimal places.'],
            ]);
        }
        /** @var numeric-string $taxStr */
        $tax = bcadd($taxStr, '0', 4);

        return DB::transaction(function () use (
            $tenant,
            $subscription,
            $plan,
            $cleanMonth,
            $periodStart,
            $periodEnd,
            $tax,
            $dueDays,
            $notes,
            $actor,
        ): PlatformInvoice {
            /** @var numeric-string $planPrice */
            $planPrice = is_numeric($plan->monthly_price) ? bcadd($plan->monthly_price, '0', 4) : '0.0000';

            $lines = [
                [
                    'line_type' => PlatformInvoiceLine::TYPE_SUBSCRIPTION,
                    'meter_key' => null,
                    'description' => "{$plan->name} Subscription ({$cleanMonth})",
                    'quantity' => '1.0000',
                    'unit_price' => $planPrice,
                    'amount' => $planPrice,
                    'line_no' => 1,
                ],
            ];

            $subtotal = $planPrice;
            $lineNo = 2;

            $meters = UsageMeter::query()
                ->where('tenant_id', $tenant->id)
                ->where('period_month', $cleanMonth)
                ->where('overage_units', '>', 0)
                ->get();

            $policies = AiQuotaPolicy::query()
                ->where('tenant_id', $tenant->id)
                ->get()
                ->keyBy('meter_key');

            foreach ($meters as $meter) {
                /** @var AiQuotaPolicy|null $policy */
                $policy = $policies->get($meter->meter_key);
                if ($policy === null) {
                    continue;
                }

                /** @var numeric-string $unitPrice */
                $unitPrice = is_numeric($policy->overage_unit_price) ? bcadd($policy->overage_unit_price, '0', 4) : '0.0000';
                if (bccomp($unitPrice, '0.0000', 4) <= 0) {
                    continue;
                }

                $qty = bcadd((string) $meter->overage_units, '0', 4);
                $lineAmount = bcmul($qty, $unitPrice, 4);
                $label = UsageMeterCatalog::labelFor($meter->meter_key);

                $lines[] = [
                    'line_type' => PlatformInvoiceLine::TYPE_USAGE_OVERAGE,
                    'meter_key' => $meter->meter_key,
                    'description' => "{$label} overage ({$cleanMonth})",
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'amount' => $lineAmount,
                    'line_no' => $lineNo++,
                ];

                $subtotal = bcadd($subtotal, $lineAmount, 4);
            }

            $total = bcadd($subtotal, $tax, 4);
            $invoiceNo = sprintf('PINV-%s-%s', str_replace('-', '', $cleanMonth), strtoupper(Str::random(5)));

            /** @var PlatformInvoice $invoice */
            $invoice = PlatformInvoice::query()->create([
                'invoice_no' => $invoiceNo,
                'tenant_id' => $tenant->id,
                'subscription_id' => $subscription->id,
                'billing_period_start' => $periodStart->toDateString(),
                'billing_period_end' => $periodEnd->toDateString(),
                'currency' => $plan->currency,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'paid_amount' => '0.0000',
                'status' => PlatformInvoice::STATUS_DRAFT,
                'due_date' => $periodEnd->copy()->addDays(max(1, $dueDays))->toDateString(),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_by' => $actor?->id,
            ]);

            foreach ($lines as $line) {
                PlatformInvoiceLine::query()->create(array_merge(
                    ['platform_invoice_id' => $invoice->id],
                    $line
                ));
            }

            return $invoice->load(['tenant', 'subscription.plan', 'lines']);
        });
    }
}
