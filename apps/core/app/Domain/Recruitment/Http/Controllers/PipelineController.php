<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\SavePipelineDefinition;
use App\Domain\Recruitment\Http\Requests\SavePipelineDefinitionRequest;
use App\Domain\Recruitment\Http\Resources\PipelineDefinitionResource;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class PipelineController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PipelineDefinition::class);

        $pipelines = PipelineDefinition::query()
            ->with(['stages', 'transitions.fromStage', 'transitions.toStage'])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return PipelineDefinitionResource::collection($pipelines);
    }

    public function show(PipelineDefinition $pipeline): PipelineDefinitionResource
    {
        Gate::authorize('view', $pipeline);

        return new PipelineDefinitionResource(
            $pipeline->load(['stages', 'transitions.fromStage', 'transitions.toStage'])
        );
    }

    public function store(
        SavePipelineDefinitionRequest $request,
        SavePipelineDefinition $savePipeline,
    ): JsonResponse {
        Gate::authorize('create', PipelineDefinition::class);

        $pipeline = $savePipeline->execute($request->validated());

        return (new PipelineDefinitionResource($pipeline))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        SavePipelineDefinitionRequest $request,
        PipelineDefinition $pipeline,
        SavePipelineDefinition $savePipeline,
    ): PipelineDefinitionResource {
        Gate::authorize('update', $pipeline);

        $updated = $savePipeline->execute($request->validated(), $pipeline);

        return new PipelineDefinitionResource($updated);
    }
}
