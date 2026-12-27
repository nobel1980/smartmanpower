<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\CreateCommissionPayout;
use App\Domain\Finance\Http\Requests\StoreCommissionPayoutRequest;
use App\Domain\Finance\Http\Resources\CommissionPayoutResource;
use App\Domain\Finance\Models\CommissionPayout;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CommissionPayoutController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CommissionPayout::class);

        $payouts = CommissionPayout::query()
            ->with(['subAgent', 'payoutAccount', 'items.commission'])
            ->orderByDesc('payout_date')
            ->orderByDesc('created_at')
            ->get();

        return CommissionPayoutResource::collection($payouts);
    }

    public function store(
        StoreCommissionPayoutRequest $request,
        CreateCommissionPayout $createPayout,
    ): JsonResponse {
        Gate::authorize('create', CommissionPayout::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{sub_agent_id: string, payout_date: string, payout_account_id: string, payment_method: string, paid_currency?: string|null, exchange_rate_id?: string|null, reference_no?: string|null, notes?: string|null, items: list<array{commission_id: string, amount: string}>} $data */
        $data = $request->validated();

        $payout = $createPayout->execute($data, $actor);

        return (new CommissionPayoutResource($payout))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
