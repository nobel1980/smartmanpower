<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\CreateDemand;
use App\Domain\Recruitment\Actions\DeleteDemand;
use App\Domain\Recruitment\Actions\DownloadDemandLetter;
use App\Domain\Recruitment\Actions\FinalizeDemandLetterUpload;
use App\Domain\Recruitment\Actions\InitiateDemandLetterUpload;
use App\Domain\Recruitment\Actions\UpdateDemand;
use App\Domain\Recruitment\Actions\UpdateDemandStatus;
use App\Domain\Recruitment\Http\Requests\ListDemandsRequest;
use App\Domain\Recruitment\Http\Requests\PresignDemandLetterRequest;
use App\Domain\Recruitment\Http\Requests\StoreDemandRequest;
use App\Domain\Recruitment\Http\Requests\UpdateDemandRequest;
use App\Domain\Recruitment\Http\Requests\UpdateDemandStatusRequest;
use App\Domain\Recruitment\Http\Resources\DemandResource;
use App\Domain\Recruitment\Models\Demand;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class DemandController extends Controller
{
    public function index(ListDemandsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Demand::class);

        $filters = $request->validated();
        $query = Demand::query()->with(['employer.contacts', 'branch', 'positions', 'demandLetterFile']);

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $like = '%'.trim($filters['search']).'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('title', 'ILIKE', $like)
                    ->orWhere('demand_code', 'ILIKE', $like)
                    ->orWhere('destination_country', 'ILIKE', $like)
                    ->orWhereHas('employer', static function ($empQuery) use ($like): void {
                        $empQuery->where('company_name', 'ILIKE', $like);
                    });
            });
        }

        foreach (['employer_id', 'status', 'destination_country'] as $field) {
            if (isset($filters[$field]) && is_string($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['trade']) && is_string($filters['trade']) && trim($filters['trade']) !== '') {
            $tradeLike = '%'.trim($filters['trade']).'%';
            $query->whereHas('positions', static function ($posQuery) use ($tradeLike): void {
                $posQuery->where('trade', 'ILIKE', $tradeLike);
            });
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;

        return DemandResource::collection(
            $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(StoreDemandRequest $request, CreateDemand $createDemand): JsonResponse
    {
        Gate::authorize('create', Demand::class);

        $actor = $request->user();
        $demand = $createDemand->execute(
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return (new DemandResource($demand))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Demand $demand): DemandResource
    {
        Gate::authorize('view', $demand);

        return new DemandResource(
            $demand->load(['employer.contacts', 'branch', 'positions', 'demandLetterFile'])
        );
    }

    public function update(
        UpdateDemandRequest $request,
        Demand $demand,
        UpdateDemand $updateDemand,
    ): DemandResource {
        Gate::authorize('update', $demand);

        $updated = $updateDemand->execute($demand, $request->validated());

        return new DemandResource($updated);
    }

    public function updateStatus(
        UpdateDemandStatusRequest $request,
        Demand $demand,
        UpdateDemandStatus $updateStatus,
    ): DemandResource {
        Gate::authorize('updateStatus', $demand);

        $actor = $request->user();
        $updated = $updateStatus->execute(
            $demand,
            (string) $request->validated('status'),
            $actor instanceof User ? $actor : null,
        );

        return new DemandResource($updated);
    }

    public function destroy(Demand $demand, DeleteDemand $deleteDemand): Response
    {
        Gate::authorize('delete', $demand);

        $deleteDemand->execute($demand);

        return response()->noContent();
    }

    public function presignLetter(
        PresignDemandLetterRequest $request,
        Demand $demand,
        InitiateDemandLetterUpload $initiateUpload,
    ): JsonResponse {
        Gate::authorize('uploadLetter', $demand);

        $actor = $request->user();
        $result = $initiateUpload->execute(
            $demand,
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return response()->json([
            'data' => (new DemandResource($result['demand']))->resolve($request),
            'upload' => $result['upload'],
        ], Response::HTTP_CREATED);
    }

    public function finalizeLetter(
        Request $request,
        Demand $demand,
        FinalizeDemandLetterUpload $finalizeUpload,
    ): DemandResource {
        Gate::authorize('uploadLetter', $demand);

        $actor = $request->user();
        $updated = $finalizeUpload->execute($demand, $actor instanceof User ? $actor : null);

        return new DemandResource($updated);
    }

    public function downloadLetter(
        Request $request,
        Demand $demand,
        DownloadDemandLetter $downloadLetter,
    ): Response {
        Gate::authorize('downloadLetter', $demand);

        /** @var User $actor */
        $actor = $request->user();
        $payload = $downloadLetter->execute($demand, $actor);

        return response($payload['content'], Response::HTTP_OK, [
            'Content-Type' => $payload['mime_type'],
            'Content-Disposition' => 'attachment; filename="'.$payload['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Watermark-Applied' => $payload['watermarked'] ? 'true' : 'false',
        ]);
    }
}
