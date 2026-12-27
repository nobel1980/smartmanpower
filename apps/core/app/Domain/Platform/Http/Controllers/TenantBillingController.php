<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Http\Resources\PlatformInvoiceResource;
use App\Domain\Platform\Models\PlatformInvoice;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Services\UsageMeteringService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Read-only subscription & usage summary for the active tenant agency (gated on settings.view).
 * Never exposes draft invoices or another tenant's billing records.
 */
final class TenantBillingController extends Controller
{
    public function summary(
        Request $request,
        TenantContext $tenantContext,
        UsageMeteringService $meteringService,
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof User || ! $user->can('settings.view')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $tenant = $tenantContext->current();
        if ($tenant === null) {
            return response()->json(['message' => 'Tenant context required.'], Response::HTTP_FORBIDDEN);
        }

        $monthRaw = $request->string('period_month')->toString();
        $month = preg_match('/^\d{4}-\d{2}$/', $monthRaw) === 1 ? $monthRaw : now()->format('Y-m');

        /** @var Subscription|null $subscription */
        $subscription = Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->latest('starts_at')
            ->with('plan')
            ->first();

        $invoices = PlatformInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', '!=', PlatformInvoice::STATUS_DRAFT)
            ->with('lines')
            ->orderByDesc('billing_period_start')
            ->get();

        return response()->json([
            'data' => [
                'period_month' => $month,
                'subscription' => $subscription !== null ? [
                    'id' => $subscription->id,
                    'status' => $subscription->status,
                    'starts_at' => $subscription->starts_at->toISOString(),
                    'ends_at' => $subscription->ends_at?->toISOString(),
                    'plan' => $subscription->plan !== null ? [
                        'id' => $subscription->plan->id,
                        'code' => $subscription->plan->code,
                        'name' => $subscription->plan->name,
                        'monthly_price' => $subscription->plan->monthly_price,
                        'currency' => $subscription->plan->currency,
                    ] : null,
                ] : null,
                'meters' => $meteringService->summaryForTenant($tenant, $month),
                'invoices' => PlatformInvoiceResource::collection($invoices)->resolve($request),
            ],
        ]);
    }
}
