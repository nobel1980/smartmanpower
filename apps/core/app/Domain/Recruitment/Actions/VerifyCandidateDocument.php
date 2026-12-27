<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\CandidateDocument;
use App\Models\User;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class VerifyCandidateDocument
{
    public function execute(
        CandidateDocument $document,
        string $status,
        ?string $rejectionReason,
        User $verifier,
    ): CandidateDocument {
        $document->loadMissing('file');
        $file = $document->file;

        if ($file === null || ! $file->isUploaded()) {
            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Cannot verify a document before upload is finalized.'
            );
        }

        if (! $file->isScanClean()) {
            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Cannot verify a document until virus scan passes as clean.'
            );
        }

        $document->update([
            'verification_status' => $status,
            'verified_by' => $verifier->id,
            'verified_at' => now(),
            'rejection_reason' => $status === CandidateDocument::STATUS_REJECTED ? $rejectionReason : null,
        ]);

        return $document->fresh(['file']) ?? $document;
    }
}
