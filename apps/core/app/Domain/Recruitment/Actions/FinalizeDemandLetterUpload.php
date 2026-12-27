<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Recruitment\Jobs\ScanUploadedFileJob;
use App\Domain\Recruitment\Models\Demand;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FinalizeDemandLetterUpload
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(Demand $demand, ?User $actor = null): Demand
    {
        $demand->loadMissing('demandLetterFile');
        $file = $demand->demandLetterFile;

        if ($file === null) {
            throw new HttpException(Response::HTTP_NOT_FOUND, 'Demand letter upload has not been initiated.');
        }

        if ($file->isUploaded()) {
            return $demand->load(['employer.contacts', 'branch', 'positions', 'demandLetterFile']);
        }

        if (! $this->storage->exists($file->storage_key)) {
            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'The demand letter has not been uploaded to storage yet.'
            );
        }

        $actualSize = $this->storage->size($file->storage_key);
        $maxSize = (int) config('documents.max_size_bytes', 15 * 1024 * 1024);

        if ($actualSize < 1 || $actualSize > $maxSize) {
            $file->update(['upload_status' => StoredFile::UPLOAD_FAILED]);
            $this->storage->delete($file->storage_key);

            throw new HttpException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Uploaded demand letter size is invalid or exceeds the maximum allowed limit.'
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
            event: 'demand_letter_uploaded',
            auditable: $demand,
            before: null,
            after: [
                'file_id' => $file->id,
                'size_bytes' => $actualSize,
                'mime_type' => $file->mime_type,
            ],
            actor: $actor,
        );

        ScanUploadedFileJob::dispatch($demand->tenant_id, $file->id);

        return $demand->fresh(['employer.contacts', 'branch', 'positions', 'demandLetterFile']) ?? $demand;
    }
}
