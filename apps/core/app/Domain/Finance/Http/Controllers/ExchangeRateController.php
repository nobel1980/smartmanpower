<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\UpsertExchangeRate;
use App\Domain\Finance\Http\Requests\StoreExchangeRateRequest;
use App\Domain\Finance\Http\Resources\ExchangeRateResource;
use App\Domain\Finance\Models\ExchangeRate;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class ExchangeRateController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ExchangeRate::class);

        $rates = ExchangeRate::query()
            ->orderByDesc('effective_date')
            ->orderBy('base_currency')
            ->orderBy('quote_currency')
            ->get();

        return ExchangeRateResource::collection($rates);
    }

    public function store(StoreExchangeRateRequest $request, UpsertExchangeRate $upsert): JsonResponse
    {
        Gate::authorize('create', ExchangeRate::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{base_currency: string, quote_currency: string, rate: string, effective_date: string, source?: string|null} $data */
        $data = $request->validated();

        $rate = $upsert->execute($data, $actor);

        return (new ExchangeRateResource($rate))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
