<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\UpsertPlan;
use App\Domain\Platform\Http\Requests\StorePlanRequest;
use App\Domain\Platform\Http\Requests\UpdatePlanRequest;
use App\Domain\Platform\Http\Resources\PlanResource;
use App\Domain\Platform\Models\Plan;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class PlanController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $plans = Plan::query()
            ->with('features')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return PlanResource::collection($plans);
    }

    public function store(StorePlanRequest $request, UpsertPlan $upsertPlan): JsonResponse
    {
        $plan = $upsertPlan->execute($request->validated());

        return (new PlanResource($plan))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdatePlanRequest $request, Plan $plan, UpsertPlan $upsertPlan): PlanResource
    {
        $updated = $upsertPlan->execute($request->validated(), $plan);

        return new PlanResource($updated);
    }
}
