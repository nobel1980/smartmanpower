<?php

namespace App\Domain\Agency\Http\Controllers;

use App\Domain\Agency\Actions\CreateBranch;
use App\Domain\Agency\Actions\DeleteBranch;
use App\Domain\Agency\Actions\UpdateBranch;
use App\Domain\Agency\Http\Requests\StoreBranchRequest;
use App\Domain\Agency\Http\Requests\UpdateBranchRequest;
use App\Domain\Agency\Http\Resources\BranchResource;
use App\Domain\Agency\Models\Branch;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class BranchController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Branch::class);

        $branches = Branch::query()->orderBy('name')->paginate();

        return BranchResource::collection($branches);
    }

    public function store(StoreBranchRequest $request, CreateBranch $createBranch): JsonResponse
    {
        Gate::authorize('create', Branch::class);

        $branch = $createBranch->execute($request->validated());

        return (new BranchResource($branch))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Branch $branch): BranchResource
    {
        Gate::authorize('view', $branch);

        return new BranchResource($branch);
    }

    public function update(
        UpdateBranchRequest $request,
        Branch $branch,
        UpdateBranch $updateBranch,
    ): BranchResource {
        Gate::authorize('update', $branch);

        $updated = $updateBranch->execute($branch, $request->validated());

        return new BranchResource($updated);
    }

    public function destroy(Branch $branch, DeleteBranch $deleteBranch): Response
    {
        Gate::authorize('delete', $branch);

        $deleteBranch->execute($branch);

        return response()->noContent();
    }
}
