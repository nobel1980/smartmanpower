<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Recruitment\Actions\DeleteCandidateDocument;
use App\Domain\Recruitment\Actions\DownloadCandidateDocument;
use App\Domain\Recruitment\Actions\FinalizeDocumentUpload;
use App\Domain\Recruitment\Actions\InitiateDocumentUpload;
use App\Domain\Recruitment\Actions\VerifyCandidateDocument;
use App\Domain\Recruitment\Http\Requests\ListExpiringDocumentsRequest;
use App\Domain\Recruitment\Http\Requests\PresignCandidateDocumentRequest;
use App\Domain\Recruitment\Http\Requests\VerifyCandidateDocumentRequest;
use App\Domain\Recruitment\Http\Resources\CandidateDocumentResource;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CandidateDocumentController extends Controller
{
    public function index(Request $request, Candidate $candidate): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CandidateDocument::class);
        Gate::authorize('view', $candidate);

        $user = $request->user();
        $allowedTypes = $user instanceof User ? DocumentTypeCatalog::accessibleTypesFor($user) : [];

        $documents = CandidateDocument::query()
            ->with('file')
            ->where('candidate_id', $candidate->id)
            ->whereIn('document_type', $allowedTypes)
            ->orderByDesc('created_at')
            ->get();

        return CandidateDocumentResource::collection($documents);
    }

    public function expiring(ListExpiringDocumentsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CandidateDocument::class);

        $user = $request->user();
        $allowedTypes = $user instanceof User ? DocumentTypeCatalog::accessibleTypesFor($user) : [];
        $filters = $request->validated();

        $days = isset($filters['days']) ? (int) $filters['days'] : (int) config('documents.expiring_soon_days', 30);
        $includeExpired = array_key_exists('include_expired', $filters) ? (bool) $filters['include_expired'] : true;
        $today = Carbon::today();
        $cutoff = $today->copy()->addDays($days)->toDateString();

        $query = CandidateDocument::query()
            ->with(['candidate', 'file'])
            ->whereIn('document_type', $allowedTypes)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $cutoff)
            ->whereHas('file', function ($fileQuery): void {
                $fileQuery->where('upload_status', StoredFile::UPLOAD_UPLOADED)
                    ->where('scan_status', '!=', StoredFile::SCAN_INFECTED);
            });

        if (! $includeExpired) {
            $query->where('expires_at', '>=', $today->toDateString());
        }

        if (isset($filters['document_type']) && is_string($filters['document_type']) && $filters['document_type'] !== '') {
            $query->where('document_type', $filters['document_type']);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;

        return CandidateDocumentResource::collection(
            $query->orderBy('expires_at')->orderBy('id')->paginate($perPage)
        );
    }

    public function presign(
        PresignCandidateDocumentRequest $request,
        Candidate $candidate,
        InitiateDocumentUpload $initiateUpload,
    ): JsonResponse {
        Gate::authorize('upload', [CandidateDocument::class, $candidate]);

        $actor = $request->user();
        $documentType = (string) $request->validated('document_type');

        if ($actor instanceof User && ! DocumentTypeCatalog::canUserAccess($actor, $documentType)) {
            abort(Response::HTTP_FORBIDDEN, 'You do not have permission to upload this document type.');
        }

        $result = $initiateUpload->execute(
            $candidate,
            $request->validated(),
            $actor instanceof User ? $actor : null,
        );

        return response()->json([
            'data' => (new CandidateDocumentResource($result['document']))->resolve($request),
            'upload' => $result['upload'],
        ], Response::HTTP_CREATED);
    }

    public function finalize(
        Request $request,
        Candidate $candidate,
        CandidateDocument $document,
        FinalizeDocumentUpload $finalizeUpload,
    ): CandidateDocumentResource {
        $this->ensureBelongsToCandidate($candidate, $document);
        Gate::authorize('upload', [CandidateDocument::class, $candidate]);

        $actor = $request->user();
        $updated = $finalizeUpload->execute($document, $actor instanceof User ? $actor : null);

        return new CandidateDocumentResource($updated);
    }

    public function verify(
        VerifyCandidateDocumentRequest $request,
        Candidate $candidate,
        CandidateDocument $document,
        VerifyCandidateDocument $verifyDocument,
    ): CandidateDocumentResource {
        $this->ensureBelongsToCandidate($candidate, $document);
        Gate::authorize('verify', $document);

        /** @var User $verifier */
        $verifier = $request->user();
        $reason = $request->validated('rejection_reason');

        $updated = $verifyDocument->execute(
            $document,
            (string) $request->validated('status'),
            is_string($reason) ? $reason : null,
            $verifier,
        );

        return new CandidateDocumentResource($updated);
    }

    public function download(
        Request $request,
        Candidate $candidate,
        CandidateDocument $document,
        DownloadCandidateDocument $downloadDocument,
    ): Response {
        $this->ensureBelongsToCandidate($candidate, $document);
        Gate::authorize('download', $document);

        /** @var User $actor */
        $actor = $request->user();
        $payload = $downloadDocument->execute($document, $actor);

        return response($payload['content'], Response::HTTP_OK, [
            'Content-Type' => $payload['mime_type'],
            'Content-Disposition' => 'attachment; filename="'.$payload['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Watermark-Applied' => $payload['watermarked'] ? 'true' : 'false',
        ]);
    }

    public function destroy(
        Candidate $candidate,
        CandidateDocument $document,
        DeleteCandidateDocument $deleteDocument,
    ): Response {
        $this->ensureBelongsToCandidate($candidate, $document);
        Gate::authorize('delete', $document);

        $deleteDocument->execute($document);

        return response()->noContent();
    }

    private function ensureBelongsToCandidate(Candidate $candidate, CandidateDocument $document): void
    {
        if ($document->candidate_id !== $candidate->id) {
            throw new NotFoundHttpException('Document not found for this candidate.');
        }
    }
}
