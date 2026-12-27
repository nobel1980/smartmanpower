<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\CreateCandidateReceivable;
use App\Domain\Finance\Actions\RecognizeReceivableRevenue;
use App\Domain\Finance\Actions\RecordCandidateReceipt;
use App\Domain\Finance\Http\Requests\StoreCandidateReceiptRequest;
use App\Domain\Finance\Http\Requests\StoreCandidateReceivableRequest;
use App\Domain\Finance\Http\Resources\CandidateReceiptResource;
use App\Domain\Finance\Http\Resources\CandidateReceivableResource;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CandidateReceivableController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CandidateReceivable::class);

        $receivables = CandidateReceivable::query()
            ->with(['candidate', 'scheduleItems', 'receipts.depositAccount', 'refunds'])
            ->orderByDesc('created_at')
            ->get();

        return CandidateReceivableResource::collection($receivables);
    }

    public function store(
        StoreCandidateReceivableRequest $request,
        CreateCandidateReceivable $createReceivable,
    ): JsonResponse {
        Gate::authorize('create', CandidateReceivable::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{receivable_code?: string|null, candidate_id: string, application_id?: string|null, issue_date: string, currency: string, total_amount: string, notes?: string|null, installments: list<array{label: string, due_date: string, amount: string, stage_code?: string|null}>} $data */
        $data = $request->validated();

        $receivable = $createReceivable->execute($data, $actor);

        return (new CandidateReceivableResource($receivable))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(CandidateReceivable $receivable): CandidateReceivableResource
    {
        Gate::authorize('view', $receivable);

        return new CandidateReceivableResource(
            $receivable->load(['candidate', 'scheduleItems', 'receipts.depositAccount', 'refunds.payoutAccount'])
        );
    }

    public function recordReceipt(
        StoreCandidateReceiptRequest $request,
        CandidateReceivable $receivable,
        RecordCandidateReceipt $recordReceipt,
    ): JsonResponse {
        Gate::authorize('view', $receivable);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{receipt_no?: string|null, payment_schedule_item_id?: string|null, receipt_date: string, paid_amount: string, paid_currency?: string|null, exchange_rate_id?: string|null, payment_method: string, deposit_account_id: string, reference_no?: string|null, notes?: string|null} $data */
        $data = $request->validated();

        $receipt = $recordReceipt->execute($receivable, $data, $actor);

        return (new CandidateReceiptResource($receipt))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function recognize(
        Request $request,
        CandidateReceivable $receivable,
        RecognizeReceivableRevenue $recognizeRevenue,
    ): CandidateReceivableResource {
        Gate::authorize('recognize', $receivable);

        $validated = $request->validate([
            'recognition_date' => ['required', 'date_format:Y-m-d'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        return new CandidateReceivableResource(
            $recognizeRevenue->execute($receivable, (string) $validated['recognition_date'], $actor)
        );
    }
}
