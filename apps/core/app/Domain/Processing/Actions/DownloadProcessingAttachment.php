<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Processing\Models\ProcessingTaskAttachment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use App\Support\Storage\DocumentWatermarker;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DownloadProcessingAttachment
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly DocumentWatermarker $watermarker,
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return array{content: string, mime_type: string, filename: string, watermarked: bool}
     */
    public function execute(ProcessingTaskAttachment $attachment, User $actor): array
    {
        $attachment->loadMissing(['file', 'task']);
        $file = $attachment->file;

        if ($file === null || ! $file->isUploaded()) {
            throw new HttpException(Response::HTTP_CONFLICT, 'Attachment upload has not been finalized yet.');
        }

        if ($file->isInfected()) {
            throw new HttpException(Response::HTTP_LOCKED, 'Attachment is quarantined due to a detected security threat.');
        }

        if (! $file->isScanClean()) {
            throw new HttpException(Response::HTTP_CONFLICT, 'Attachment is pending virus scan.');
        }

        $rawContent = $this->storage->get($file->storage_key);
        $tenant = $this->tenantContext->current();
        $tenantName = $tenant instanceof Tenant ? $tenant->name : 'SmartManpower';
        $watermarkText = sprintf(
            '%s | %s | %s',
            $tenantName,
            $actor->email,
            now()->utc()->format('Y-m-d H:i \U\T\C'),
        );

        $result = $this->watermarker->watermark($rawContent, $file->mime_type, $watermarkText);

        if ($attachment->task !== null) {
            $this->auditLogger->recordViewed($attachment->task, $actor);
            $this->auditLogger->record(
                event: 'processing_attachment_downloaded',
                auditable: $attachment->task,
                before: null,
                after: [
                    'file_id' => $file->id,
                    'watermarked' => $result['applied'],
                ],
                actor: $actor,
            );
        }

        $cleaned = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file->original_name));

        return [
            'content' => $result['content'],
            'mime_type' => $file->mime_type,
            'filename' => is_string($cleaned) && $cleaned !== '' ? $cleaned : 'attachment',
            'watermarked' => $result['applied'],
        ];
    }
}
