<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\ApproveCandidateRefund;
use App\Domain\Finance\Actions\CreateCandidateRefund;
use App\Domain\Finance\Actions\PayCandidateRefund;
use App\Domain\Finance\Http\Requests\StoreCandidateRefundRequest;
use App\Domain\Finance\Http\Resources\CandidateRefundResource;
use App\Domain\Finance\Models\CandidateRefund;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CandidateRefundController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CandidateRefund::class);

        $refunds = CandidateRefund::query()
            ->with(['receivable.candidate', 'payoutAccount', 'processingTask'])
            ->orderByDesc('created_at')
            ->get();

        return CandidateRefundResource::collection($refunds);
    }

    public function store(
        StoreCandidateRefundRequest $request,
        CreateCandidateRefund $createRefund,
    ): JsonResponse {
        Gate::authorize('create', CandidateRefund::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{candidate_receivable_id: string, processing_task_id?: string|null, refund_date: string, amount: string, reason_type: string, reason: string, payout_account_id: string} $data */
        $data = $request->validated();

        $refund = $createRefund->execute($data, $actor);

        return (new CandidateRefundResource($refund))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function approve(
        Request $request,
        CandidateRefund $refund,
        ApproveCandidateRefund $approveRefund,
    ): CandidateRefundResource {
        Gate::authorize('approve', $refund);

        /** @var User $actor */
        $actor = $request->user();

        return new CandidateRefundResource($approveRefund->execute($refund, $actor));
    }

    public function pay(
        Request $request,
        CandidateRefund $refund,
        PayCandidateRefund $payRefund,
    ): CandidateRefundResource {
        Gate::authorize('pay', $refund);

        $validated = $request->validate([
            'payout_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $dateRaw = $validated['payout_date'] ?? null;

        return new CandidateRefundResource(
            $payRefund->execute($refund, is_string($dateRaw) ? $dateRaw : null, $actor)
        );
    }
}
