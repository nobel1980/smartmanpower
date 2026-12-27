<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\CreateCommissionRule;
use App\Domain\Finance\Actions\UpdateCommissionRule;
use App\Domain\Finance\Http\Requests\StoreCommissionRuleRequest;
use App\Domain\Finance\Http\Requests\UpdateCommissionRuleRequest;
use App\Domain\Finance\Http\Resources\CommissionRuleResource;
use App\Domain\Finance\Models\CommissionRule;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CommissionRuleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CommissionRule::class);

        $rules = CommissionRule::query()
            ->with(['subAgent', 'demand'])
            ->orderBy('priority')
            ->orderBy('name')
            ->get();

        return CommissionRuleResource::collection($rules);
    }

    public function store(
        StoreCommissionRuleRequest $request,
        CreateCommissionRule $createRule,
    ): JsonResponse {
        Gate::authorize('create', CommissionRule::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name: string, sub_agent_id?: string|null, demand_id?: string|null, calculation_type: string, fixed_amount?: string|null, percent_rate?: string|null, currency: string, trigger_stage_code?: string|null, priority?: int, is_active?: bool} $data */
        $data = $request->validated();

        $rule = $createRule->execute($data, $actor);

        return (new CommissionRuleResource($rule))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateCommissionRuleRequest $request,
        CommissionRule $commissionRule,
        UpdateCommissionRule $updateRule,
    ): CommissionRuleResource {
        Gate::authorize('update', $commissionRule);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name?: string, priority?: int, is_active?: bool, trigger_stage_code?: string|null} $data */
        $data = $request->validated();

        return new CommissionRuleResource($updateRule->execute($commissionRule, $data, $actor));
    }
}
