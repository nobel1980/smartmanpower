<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\CreateFiscalPeriod;
use App\Domain\Finance\Actions\LockFiscalPeriod;
use App\Domain\Finance\Actions\UnlockFiscalPeriod;
use App\Domain\Finance\Http\Requests\LockFiscalPeriodRequest;
use App\Domain\Finance\Http\Requests\StoreFiscalPeriodRequest;
use App\Domain\Finance\Http\Requests\UnlockFiscalPeriodRequest;
use App\Domain\Finance\Http\Resources\FiscalPeriodResource;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class FiscalPeriodController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', FiscalPeriod::class);

        $periods = FiscalPeriod::query()
            ->with('lockedBy')
            ->orderByDesc('start_date')
            ->get();

        return FiscalPeriodResource::collection($periods);
    }

    public function store(StoreFiscalPeriodRequest $request, CreateFiscalPeriod $createPeriod): JsonResponse
    {
        Gate::authorize('create', FiscalPeriod::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name: string, start_date: string, end_date: string} $data */
        $data = $request->validated();

        $period = $createPeriod->execute($data, $actor);

        return (new FiscalPeriodResource($period))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function lock(
        LockFiscalPeriodRequest $request,
        FiscalPeriod $period,
        LockFiscalPeriod $lockPeriod,
    ): FiscalPeriodResource {
        Gate::authorize('lock', $period);

        /** @var User $actor */
        $actor = $request->user();
        $reasonRaw = $request->validated('reason');
        $reason = is_string($reasonRaw) ? $reasonRaw : null;

        return new FiscalPeriodResource($lockPeriod->execute($period, $reason, $actor));
    }

    public function unlock(
        UnlockFiscalPeriodRequest $request,
        FiscalPeriod $period,
        UnlockFiscalPeriod $unlockPeriod,
    ): FiscalPeriodResource {
        Gate::authorize('unlock', $period);

        /** @var User $actor */
        $actor = $request->user();
        $reason = (string) $request->validated('reason');

        return new FiscalPeriodResource($unlockPeriod->execute($period, $reason, $actor));
    }
}
