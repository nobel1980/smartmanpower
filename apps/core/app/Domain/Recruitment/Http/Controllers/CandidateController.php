<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\CreateCandidate;
use App\Domain\Recruitment\Actions\DeleteCandidate;
use App\Domain\Recruitment\Actions\FindCandidateDuplicates;
use App\Domain\Recruitment\Actions\UpdateCandidate;
use App\Domain\Recruitment\Http\Requests\CheckCandidateDuplicatesRequest;
use App\Domain\Recruitment\Http\Requests\ListCandidatesRequest;
use App\Domain\Recruitment\Http\Requests\StoreCandidateRequest;
use App\Domain\Recruitment\Http\Requests\UpdateCandidateRequest;
use App\Domain\Recruitment\Http\Resources\CandidateDetailResource;
use App\Domain\Recruitment\Http\Resources\CandidateResource;
use App\Domain\Recruitment\Models\Candidate;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Crypto\BlindIndexer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CandidateController extends Controller
{
    public function index(
        ListCandidatesRequest $request,
        BlindIndexer $indexer,
        TenantContext $tenantContext,
    ): AnonymousResourceCollection {
        Gate::authorize('viewAny', Candidate::class);

        $filters = $request->validated();
        $tenantId = $tenantContext->id() ?? '';
        $query = Candidate::query()->with(['branch', 'subAgent']);

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $term = trim($filters['search']);
            $like = '%'.$term.'%';
            $passportNorm = $indexer->normalizePassport($term);
            $nidNorm = $indexer->normalizeNationalId($term);
            $phoneNorm = $indexer->normalizePhone($term);

            $passportBidx = $passportNorm !== '' ? $indexer->hash($tenantId, 'passport_no', $passportNorm) : null;
            $nidBidx = $nidNorm !== '' ? $indexer->hash($tenantId, 'national_id', $nidNorm) : null;

            $query->where(function ($builder) use ($like, $passportBidx, $nidBidx, $phoneNorm): void {
                $builder->where('full_name', 'ILIKE', $like)
                    ->orWhere('candidate_code', 'ILIKE', $like)
                    ->orWhere('phone', 'ILIKE', $like)
                    ->orWhere('primary_trade', 'ILIKE', $like);

                if ($phoneNorm !== '') {
                    $builder->orWhere('phone_normalized', $phoneNorm);
                }

                if ($passportBidx !== null) {
                    $builder->orWhere('passport_no_bidx', $passportBidx);
                }

                if ($nidBidx !== null) {
                    $builder->orWhere('national_id_bidx', $nidBidx);
                }
            });
        }

        foreach (['branch_id', 'sub_agent_id', 'gender', 'primary_trade'] as $field) {
            if (isset($filters[$field]) && is_string($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }

        $sort = isset($filters['sort']) && is_string($filters['sort']) ? $filters['sort'] : 'newest';
        match ($sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'name_asc' => $query->orderBy('full_name')->orderBy('id'),
            'name_desc' => $query->orderByDesc('full_name')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;

        return CandidateResource::collection($query->paginate($perPage));
    }

    public function checkDuplicates(
        CheckCandidateDuplicatesRequest $request,
        FindCandidateDuplicates $findDuplicates,
    ): JsonResponse {
        Gate::authorize('create', Candidate::class);

        $passport = $request->validated('passport_no');
        $phone = $request->validated('phone');
        $ignoreId = $request->validated('ignore_id');

        $matches = $findDuplicates->execute(
            is_string($passport) ? $passport : null,
            is_string($phone) ? $phone : null,
            is_string($ignoreId) ? $ignoreId : null,
        );

        return response()->json(['data' => $matches]);
    }

    public function store(StoreCandidateRequest $request, CreateCandidate $createCandidate): JsonResponse
    {
        Gate::authorize('create', Candidate::class);

        $actor = $request->user();
        $candidate = $createCandidate->execute(
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return (new CandidateDetailResource($candidate))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Candidate $candidate, AuditLogger $auditLogger): CandidateDetailResource
    {
        Gate::authorize('view', $candidate);

        $auditLogger->recordViewed($candidate);

        return new CandidateDetailResource(
            $candidate->load(['branch', 'subAgent', 'skills', 'experiences'])
        );
    }

    public function update(
        UpdateCandidateRequest $request,
        Candidate $candidate,
        UpdateCandidate $updateCandidate,
    ): CandidateDetailResource {
        Gate::authorize('update', $candidate);

        $updated = $updateCandidate->execute($candidate, $request->validated());

        return new CandidateDetailResource($updated);
    }

    public function destroy(Candidate $candidate, DeleteCandidate $deleteCandidate): Response
    {
        Gate::authorize('delete', $candidate);

        $deleteCandidate->execute($candidate);

        return response()->noContent();
    }
}
