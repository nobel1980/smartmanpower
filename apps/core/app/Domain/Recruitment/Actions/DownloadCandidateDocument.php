<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use App\Support\Storage\DocumentWatermarker;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DownloadCandidateDocument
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
    public function execute(CandidateDocument $document, User $actor): array
    {
        $document->loadMissing('file');
        $file = $document->file;

        if ($file === null || ! $file->isUploaded()) {
            throw new HttpException(
                Response::HTTP_CONFLICT,
                'Document upload has not been finalized yet.'
            );
        }

        if ($file->isInfected()) {
            throw new HttpException(
                Response::HTTP_LOCKED,
                'Document is quarantined due to a detected security threat.'
            );
        }

        if ($file->scan_status !== StoredFile::SCAN_CLEAN) {
            throw new HttpException(
                Response::HTTP_CONFLICT,
                'Document is pending virus scan and cannot be downloaded yet.'
            );
        }

        $rawContent = $this->storage->get($file->storage_key);
        $tenantName = $this->resolveTenantName();
        $watermarkText = sprintf(
            '%s | %s | %s',
            $tenantName,
            $actor->email,
            now()->utc()->format('Y-m-d H:i \U\T\C'),
        );

        $result = $this->watermarker->watermark($rawContent, $file->mime_type, $watermarkText);

        $this->auditLogger->recordViewed($document, $actor);
        $this->auditLogger->record(
            event: 'downloaded',
            auditable: $document,
            before: null,
            after: [
                'document_type' => $document->document_type,
                'file_id' => $file->id,
                'watermarked' => $result['applied'],
            ],
            actor: $actor,
        );

        $safeFilename = $this->sanitizeFilename($file->original_name);

        return [
            'content' => $result['content'],
            'mime_type' => $file->mime_type,
            'filename' => $safeFilename,
            'watermarked' => $result['applied'],
        ];
    }

    private function resolveTenantName(): string
    {
        $tenant = $this->tenantContext->current();

        if ($tenant instanceof Tenant) {
            return $tenant->name;
        }

        return 'SmartManpower';
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = basename($filename);
        $cleaned = preg_replace('/[^A-Za-z0-9._-]/', '_', $base);

        return is_string($cleaned) && $cleaned !== '' ? $cleaned : 'document';
    }
}
