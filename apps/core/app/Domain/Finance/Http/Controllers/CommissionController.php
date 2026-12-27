<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\AccrueCommission;
use App\Domain\Finance\Actions\ReverseCommission;
use App\Domain\Finance\Http\Requests\ReverseJournalEntryRequest;
use App\Domain\Finance\Http\Requests\StoreCommissionRequest;
use App\Domain\Finance\Http\Resources\CommissionResource;
use App\Domain\Finance\Models\Commission;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CommissionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Commission::class);

        $commissions = Commission::query()
            ->with(['subAgent', 'candidate', 'rule'])
            ->orderByDesc('created_at')
            ->get();

        return CommissionResource::collection($commissions);
    }

    public function store(
        StoreCommissionRequest $request,
        AccrueCommission $accrueCommission,
    ): JsonResponse {
        Gate::authorize('create', Commission::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{sub_agent_id: string, candidate_id: string, application_id?: string|null, commission_rule_id?: string|null, stage_code?: string|null, entry_date: string, amount?: string|null, base_amount?: string|null, currency?: string|null, notes?: string|null} $data */
        $data = $request->validated();

        $commission = $accrueCommission->execute($data, $actor);

        return (new CommissionResource($commission))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function reverse(
        ReverseJournalEntryRequest $request,
        Commission $commission,
        ReverseCommission $reverseCommission,
    ): CommissionResource {
        Gate::authorize('reverse', $commission);

        /** @var User $actor */
        $actor = $request->user();
        $entryDate = (string) $request->validated('entry_date');
        $reason = (string) $request->validated('reason');

        return new CommissionResource($reverseCommission->execute($commission, $entryDate, $reason, $actor));
    }
}
