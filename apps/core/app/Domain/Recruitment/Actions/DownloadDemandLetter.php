<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Demand;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use App\Support\Storage\DocumentWatermarker;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DownloadDemandLetter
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
    public function execute(Demand $demand, User $actor): array
    {
        $demand->loadMissing('demandLetterFile');
        $file = $demand->demandLetterFile;

        if ($file === null) {
            throw new HttpException(Response::HTTP_NOT_FOUND, 'No demand letter is attached to this demand.');
        }

        if (! $file->isUploaded()) {
            throw new HttpException(Response::HTTP_CONFLICT, 'Demand letter upload has not been finalized yet.');
        }

        if ($file->isInfected()) {
            throw new HttpException(Response::HTTP_LOCKED, 'Demand letter is quarantined due to a detected security threat.');
        }

        if (! $file->isScanClean()) {
            throw new HttpException(Response::HTTP_CONFLICT, 'Demand letter is pending virus scan.');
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

        $this->auditLogger->recordViewed($demand, $actor);
        $this->auditLogger->record(
            event: 'demand_letter_downloaded',
            auditable: $demand,
            before: null,
            after: [
                'file_id' => $file->id,
                'watermarked' => $result['applied'],
            ],
            actor: $actor,
        );

        $cleaned = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file->original_name));

        return [
            'content' => $result['content'],
            'mime_type' => $file->mime_type,
            'filename' => is_string($cleaned) && $cleaned !== '' ? $cleaned : 'demand-letter',
            'watermarked' => $result['applied'],
        ];
    }
}
