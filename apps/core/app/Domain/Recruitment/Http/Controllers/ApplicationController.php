<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\CreateApplication;
use App\Domain\Recruitment\Actions\DeleteApplication;
use App\Domain\Recruitment\Actions\TransitionApplicationStage;
use App\Domain\Recruitment\Actions\UpdateApplicationTask;
use App\Domain\Recruitment\Http\Requests\ListApplicationsRequest;
use App\Domain\Recruitment\Http\Requests\StoreApplicationRequest;
use App\Domain\Recruitment\Http\Requests\TransitionApplicationRequest;
use App\Domain\Recruitment\Http\Requests\UpdateApplicationTaskRequest;
use App\Domain\Recruitment\Http\Resources\ApplicationResource;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationTask;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ApplicationController extends Controller
{
    public function index(ListApplicationsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Application::class);

        $filters = $request->validated();
        $query = Application::query()->with([
            'candidate',
            'demand.employer',
            'position',
            'currentStage',
            'pipeline.transitions.toStage',
            'tasks',
        ]);

        foreach (['pipeline_definition_id', 'demand_id', 'demand_position_id', 'candidate_id', 'current_stage_id'] as $field) {
            if (isset($filters[$field]) && is_string($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $like = '%'.trim($filters['search']).'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('application_code', 'ILIKE', $like)
                    ->orWhereHas('candidate', static function ($candQuery) use ($like): void {
                        $candQuery->where('full_name', 'ILIKE', $like)
                            ->orWhere('candidate_code', 'ILIKE', $like);
                    })
                    ->orWhereHas('demand', static function ($demQuery) use ($like): void {
                        $demQuery->where('title', 'ILIKE', $like)
                            ->orWhere('demand_code', 'ILIKE', $like);
                    });
            });
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 100;

        return ApplicationResource::collection(
            $query->orderByDesc('stage_entered_at')->orderByDesc('id')->paginate($perPage)
        );
    }

    public function store(
        StoreApplicationRequest $request,
        CreateApplication $createApplication,
    ): JsonResponse {
        Gate::authorize('create', Application::class);

        $actor = $request->user();
        $application = $createApplication->execute(
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return (new ApplicationResource($application))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Application $application): ApplicationResource
    {
        Gate::authorize('view', $application);

        return new ApplicationResource(
            $application->load([
                'candidate',
                'demand.employer',
                'position',
                'currentStage',
                'pipeline.transitions.toStage',
                'tasks',
                'stageHistory.fromStage',
                'stageHistory.toStage',
                'stageHistory.mover',
            ])
        );
    }

    public function transition(
        TransitionApplicationRequest $request,
        Application $application,
        TransitionApplicationStage $transitionStage,
    ): ApplicationResource {
        Gate::authorize('transition', $application);

        /** @var User $actor */
        $actor = $request->user();
        $note = $request->validated('note');

        $updated = $transitionStage->execute(
            $application,
            (string) $request->validated('to_stage_id'),
            is_string($note) ? $note : null,
            $actor,
        );

        return new ApplicationResource($updated->load('pipeline.transitions.toStage'));
    }

    public function updateTask(
        UpdateApplicationTaskRequest $request,
        Application $application,
        ApplicationTask $task,
        UpdateApplicationTask $updateTask,
    ): JsonResponse {
        if ($task->application_id !== $application->id) {
            throw new NotFoundHttpException('Task not found for this application.');
        }

        Gate::authorize('manageTask', $application);

        $updated = $updateTask->execute($task, (string) $request->validated('status'));

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'stage_id' => $updated->stage_id,
                'title' => $updated->title,
                'category' => $updated->category,
                'assigned_role' => $updated->assigned_role,
                'status' => $updated->status,
                'due_at' => $updated->due_at?->toIso8601String(),
                'completed_at' => $updated->completed_at?->toIso8601String(),
            ],
        ]);
    }

    public function destroy(Application $application, DeleteApplication $deleteApplication): Response
    {
        Gate::authorize('delete', $application);

        $deleteApplication->execute($application);

        return response()->noContent();
    }
}
