<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\CreateEmployer;
use App\Domain\Recruitment\Actions\DeleteEmployer;
use App\Domain\Recruitment\Actions\UpdateEmployer;
use App\Domain\Recruitment\Http\Requests\ListEmployersRequest;
use App\Domain\Recruitment\Http\Requests\StoreEmployerRequest;
use App\Domain\Recruitment\Http\Requests\UpdateEmployerRequest;
use App\Domain\Recruitment\Http\Resources\EmployerResource;
use App\Domain\Recruitment\Models\Employer;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class EmployerController extends Controller
{
    public function index(ListEmployersRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Employer::class);

        $filters = $request->validated();
        $query = Employer::query()->with('contacts')->withCount('demands');

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $like = '%'.trim($filters['search']).'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('company_name', 'ILIKE', $like)
                    ->orWhere('employer_code', 'ILIKE', $like)
                    ->orWhere('country', 'ILIKE', $like)
                    ->orWhere('city', 'ILIKE', $like);
            });
        }

        if (isset($filters['country']) && is_string($filters['country']) && trim($filters['country']) !== '') {
            $query->where('country', trim($filters['country']));
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;

        return EmployerResource::collection(
            $query->orderBy('company_name')->orderBy('id')->paginate($perPage)
        );
    }

    public function store(StoreEmployerRequest $request, CreateEmployer $createEmployer): JsonResponse
    {
        Gate::authorize('create', Employer::class);

        $actor = $request->user();
        $employer = $createEmployer->execute(
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return (new EmployerResource($employer))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Employer $employer): EmployerResource
    {
        Gate::authorize('view', $employer);

        return new EmployerResource($employer->load('contacts')->loadCount('demands'));
    }

    public function update(
        UpdateEmployerRequest $request,
        Employer $employer,
        UpdateEmployer $updateEmployer,
    ): EmployerResource {
        Gate::authorize('update', $employer);

        $updated = $updateEmployer->execute($employer, $request->validated());

        return new EmployerResource($updated->loadCount('demands'));
    }

    public function destroy(Employer $employer, DeleteEmployer $deleteEmployer): Response
    {
        Gate::authorize('delete', $employer);

        $deleteEmployer->execute($employer);

        return response()->noContent();
    }
}
