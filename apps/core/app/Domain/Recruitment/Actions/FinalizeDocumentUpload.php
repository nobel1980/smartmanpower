<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Recruitment\Jobs\ScanUploadedFileJob;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FinalizeDocumentUpload
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(CandidateDocument $document, ?User $actor = null): CandidateDocument
    {
        $document->loadMissing('file');
        $file = $document->file;

        if ($file === null) {
            throw new HttpException(Response::HTTP_NOT_FOUND, 'Document file record is missing.');
        }

        if ($file->isUploaded()) {
            return $document;
        }

        if (! $this->storage->exists($file->storage_key)) {
            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'The file has not been uploaded to storage yet.'
            );
        }

        $actualSize = $this->storage->size($file->storage_key);
        $maxSize = (int) config('documents.max_size_bytes', 15 * 1024 * 1024);

        if ($actualSize < 1 || $actualSize > $maxSize) {
            $file->update(['upload_status' => StoredFile::UPLOAD_FAILED]);
            $this->storage->delete($file->storage_key);

            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Uploaded file size is invalid or exceeds the maximum allowed limit.'
            );
        }

        $bytes = $this->storage->get($file->storage_key);
        $sha256 = hash('sha256', $bytes);

        $file->update([
            'size_bytes' => $actualSize,
            'sha256' => $sha256,
            'upload_status' => StoredFile::UPLOAD_UPLOADED,
            'scan_status' => StoredFile::SCAN_PENDING,
        ]);

        $this->auditLogger->record(
            event: 'uploaded',
            auditable: $document,
            before: null,
            after: [
                'file_id' => $file->id,
                'document_type' => $document->document_type,
                'size_bytes' => $actualSize,
                'mime_type' => $file->mime_type,
            ],
            actor: $actor,
        );

        ScanUploadedFileJob::dispatch($document->tenant_id, $file->id);

        return $document->fresh(['file']) ?? $document;
    }
}
