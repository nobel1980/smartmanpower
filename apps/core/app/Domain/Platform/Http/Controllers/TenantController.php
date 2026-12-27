<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\OnboardAgency;
use App\Domain\Platform\Actions\SetTenantFeatureFlag;
use App\Domain\Platform\Actions\UpdateTenant;
use App\Domain\Platform\Http\Requests\OnboardAgencyRequest;
use App\Domain\Platform\Http\Requests\SetTenantFeatureFlagRequest;
use App\Domain\Platform\Http\Requests\UpdateTenantRequest;
use App\Domain\Platform\Http\Resources\TenantResource;
use App\Domain\Platform\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class TenantController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $tenants = Tenant::query()
            ->with(['activeSubscription.plan', 'featureFlags'])
            ->orderBy('name')
            ->paginate();

        return TenantResource::collection($tenants);
    }

    public function store(OnboardAgencyRequest $request, OnboardAgency $onboardAgency): JsonResponse
    {
        /** @var array{name: string, slug: string, plan_code: string, admin_name: string, admin_email: string, admin_password: string, hq_branch_name?: string|null, hq_branch_code?: string|null, hq_branch_city?: string|null} $data */
        $data = $request->validated();
        $tenant = $onboardAgency->execute($data);

        return (new TenantResource($tenant))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Tenant $tenant): TenantResource
    {
        return new TenantResource($tenant->load(['activeSubscription.plan', 'featureFlags']));
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant, UpdateTenant $updateTenant): TenantResource
    {
        $updated = $updateTenant->execute($tenant, $request->validated());

        return new TenantResource($updated);
    }

    public function setFeatureFlag(
        SetTenantFeatureFlagRequest $request,
        Tenant $tenant,
        SetTenantFeatureFlag $setFeatureFlag,
    ): TenantResource {
        $featureKey = (string) $request->validated('feature_key');
        $enabledRaw = $request->validated('enabled');
        $limitRaw = $request->validated('limit_value');

        $setFeatureFlag->execute(
            $tenant,
            $featureKey,
            is_bool($enabledRaw) ? $enabledRaw : null,
            is_int($limitRaw) ? $limitRaw : null,
        );

        return new TenantResource($tenant->load(['activeSubscription.plan', 'featureFlags']));
    }
}
