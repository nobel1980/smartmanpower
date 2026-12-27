<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\CreateSubAgent;
use App\Domain\Recruitment\Http\Requests\StoreSubAgentRequest;
use App\Domain\Recruitment\Http\Resources\SubAgentResource;
use App\Domain\Recruitment\Models\SubAgent;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class SubAgentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', SubAgent::class);

        return SubAgentResource::collection(
            SubAgent::query()->orderBy('name')->paginate(100)
        );
    }

    public function store(StoreSubAgentRequest $request, CreateSubAgent $createSubAgent): JsonResponse
    {
        Gate::authorize('create', SubAgent::class);

        $subAgent = $createSubAgent->execute($request->validated());

        return (new SubAgentResource($subAgent))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
