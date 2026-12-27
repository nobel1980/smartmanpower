<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Processing\Models\ProcessingTaskAttachment;
use App\Domain\Recruitment\Jobs\ScanUploadedFileJob;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FinalizeProcessingAttachmentUpload
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(ProcessingTaskAttachment $attachment, ?User $actor = null): ProcessingTaskAttachment
    {
        $attachment->loadMissing(['file', 'task']);
        $file = $attachment->file;

        if ($file === null) {
            throw new HttpException(Response::HTTP_NOT_FOUND, 'Attachment file record is missing.');
        }

        if ($file->isUploaded()) {
            return $attachment;
        }

        if (! $this->storage->exists($file->storage_key)) {
            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'The attachment has not been uploaded to storage yet.'
            );
        }

        $actualSize = $this->storage->size($file->storage_key);
        $maxSize = (int) config('documents.max_size_bytes', 15 * 1024 * 1024);

        if ($actualSize < 1 || $actualSize > $maxSize) {
            $file->update(['upload_status' => StoredFile::UPLOAD_FAILED]);
            $this->storage->delete($file->storage_key);

            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Uploaded attachment size is invalid or exceeds the maximum allowed limit.'
            );
        }

        $bytes = $this->storage->get($file->storage_key);

        $file->update([
            'size_bytes' => $actualSize,
            'sha256' => hash('sha256', $bytes),
            'upload_status' => StoredFile::UPLOAD_UPLOADED,
            'scan_status' => StoredFile::SCAN_PENDING,
        ]);

        $this->auditLogger->record(
            event: 'processing_attachment_uploaded',
            auditable: $attachment->task,
            before: null,
            after: [
                'file_id' => $file->id,
                'size_bytes' => $actualSize,
                'mime_type' => $file->mime_type,
            ],
            actor: $actor,
        );

        ScanUploadedFileJob::dispatch($attachment->tenant_id, $file->id);

        return $attachment->fresh(['file']) ?? $attachment;
    }
}
