<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\ChangeTenantSubscription;
use App\Domain\Platform\Actions\GeneratePlatformInvoice;
use App\Domain\Platform\Actions\IssuePlatformInvoice;
use App\Domain\Platform\Actions\MarkPlatformInvoicePaid;
use App\Domain\Platform\Actions\UpsertQuotaPolicy;
use App\Domain\Platform\Actions\VoidPlatformInvoice;
use App\Domain\Platform\Http\Requests\GeneratePlatformInvoiceRequest;
use App\Domain\Platform\Http\Requests\PayPlatformInvoiceRequest;
use App\Domain\Platform\Http\Requests\RecordUsageRequest;
use App\Domain\Platform\Http\Requests\UpdateTenantSubscriptionRequest;
use App\Domain\Platform\Http\Requests\UpsertQuotaPolicyRequest;
use App\Domain\Platform\Http\Resources\AiQuotaPolicyResource;
use App\Domain\Platform\Http\Resources\PlatformInvoiceResource;
use App\Domain\Platform\Http\Resources\TenantResource;
use App\Domain\Platform\Http\Resources\UsageMeterResource;
use App\Domain\Platform\Models\PlatformInvoice;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Services\UsageMeteringService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class PlatformBillingController extends Controller
{
    public function updateSubscription(
        UpdateTenantSubscriptionRequest $request,
        Tenant $tenant,
        ChangeTenantSubscription $changeSubscription,
    ): TenantResource {
        /** @var array{plan_code: string, status: string, ends_at?: string|null} $data */
        $data = $request->validated();
        $changeSubscription->execute($tenant, $data);

        return new TenantResource($tenant->load(['activeSubscription.plan', 'featureFlags']));
    }

    public function usageIndex(Request $request, UsageMeteringService $meteringService): JsonResponse
    {
        $monthRaw = $request->string('period_month')->toString();
        $month = preg_match('/^\d{4}-\d{2}$/', $monthRaw) === 1 ? $monthRaw : now()->format('Y-m');
        $tenantIdFilter = $request->string('tenant_id')->toString();

        $query = Tenant::query()->with(['activeSubscription.plan'])->orderBy('name');
        if ($tenantIdFilter !== '') {
            $query->where('id', $tenantIdFilter);
        }

        $items = [];
        foreach ($query->get() as $tenant) {
            $items[] = [
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'tenant_slug' => $tenant->slug,
                'tenant_status' => $tenant->status,
                'plan_name' => $tenant->activeSubscription?->plan?->name,
                'meters' => $meteringService->summaryForTenant($tenant, $month),
            ];
        }

        return response()->json([
            'data' => [
                'period_month' => $month,
                'tenants' => $items,
            ],
        ]);
    }

    public function recordUsage(RecordUsageRequest $request, UsageMeteringService $meteringService): JsonResponse
    {
        /** @var array{tenant_id: string, meter_key: string, units: int, period_month?: string|null, idempotency_key?: string|null, metadata?: array<string, mixed>|null} $data */
        $data = $request->validated();

        /** @var Tenant $tenant */
        $tenant = Tenant::query()->findOrFail($data['tenant_id']);

        $meter = $meteringService->record(
            tenant: $tenant,
            meterKey: $data['meter_key'],
            units: (int) $data['units'],
            idempotencyKey: $data['idempotency_key'] ?? null,
            metadata: $data['metadata'] ?? [],
            periodMonth: $data['period_month'] ?? null,
        );

        return (new UsageMeterResource($meter))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function upsertQuotaPolicy(
        UpsertQuotaPolicyRequest $request,
        Tenant $tenant,
        UpsertQuotaPolicy $upsertPolicy,
    ): AiQuotaPolicyResource {
        /** @var array{meter_key: string, monthly_limit?: int|null, hard_cap?: bool, overage_unit_price?: string|null, currency?: string|null, warn_threshold_pct?: int} $data */
        $data = $request->validated();

        return new AiQuotaPolicyResource($upsertPolicy->execute($tenant, $data));
    }

    public function invoicesIndex(Request $request): AnonymousResourceCollection
    {
        $query = PlatformInvoice::query()
            ->with(['tenant', 'lines'])
            ->orderByDesc('billing_period_start')
            ->orderByDesc('created_at');

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (string) $request->string('tenant_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        return PlatformInvoiceResource::collection($query->get());
    }

    public function generateInvoice(
        GeneratePlatformInvoiceRequest $request,
        GeneratePlatformInvoice $generateInvoice,
    ): JsonResponse {
        /** @var array{tenant_id: string, period_month: string, tax_amount?: string|null, due_days?: int, notes?: string|null} $data */
        $data = $request->validated();

        /** @var Tenant $tenant */
        $tenant = Tenant::query()->findOrFail($data['tenant_id']);
        $actor = Auth::guard('platform')->user();

        $invoice = $generateInvoice->execute(
            tenant: $tenant,
            periodMonth: $data['period_month'],
            taxAmount: $data['tax_amount'] ?? '0.0000',
            dueDays: $data['due_days'] ?? 14,
            notes: $data['notes'] ?? null,
            actor: $actor instanceof PlatformUser ? $actor : null,
        );

        return (new PlatformInvoiceResource($invoice))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function showInvoice(PlatformInvoice $invoice): PlatformInvoiceResource
    {
        return new PlatformInvoiceResource($invoice->load(['tenant', 'subscription.plan', 'lines']));
    }

    public function issueInvoice(PlatformInvoice $invoice, IssuePlatformInvoice $issue): PlatformInvoiceResource
    {
        return new PlatformInvoiceResource($issue->execute($invoice));
    }

    public function payInvoice(
        PayPlatformInvoiceRequest $request,
        PlatformInvoice $invoice,
        MarkPlatformInvoicePaid $markPaid,
    ): PlatformInvoiceResource {
        /** @var array{payment_method: string, payment_reference?: string|null, notes?: string|null} $data */
        $data = $request->validated();

        return new PlatformInvoiceResource($markPaid->execute($invoice, $data));
    }

    public function voidInvoice(PlatformInvoice $invoice, VoidPlatformInvoice $void): PlatformInvoiceResource
    {
        return new PlatformInvoiceResource($void->execute($invoice));
    }
}
