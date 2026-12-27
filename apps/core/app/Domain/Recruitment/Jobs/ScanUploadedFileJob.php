<?php

namespace App\Domain\Recruitment\Jobs;

use App\Domain\Agency\Models\StoredFile;
use App\Support\Audit\AuditLogger;
use App\Support\Storage\Contracts\DocumentStorage;
use App\Support\Storage\Contracts\VirusScanner;
use App\Support\Tenancy\Contracts\TenantAware;
use App\Support\Tenancy\Middleware\SetTenantForJob;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ScanUploadedFileJob implements ShouldQueue, TenantAware
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $fileId,
    ) {}

    public function tenantId(): string
    {
        return $this->tenantId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new SetTenantForJob(app(TenantContext::class))];
    }

    public function handle(
        DocumentStorage $storage,
        VirusScanner $scanner,
        AuditLogger $auditLogger,
    ): void {
        $file = StoredFile::query()->find($this->fileId);

        if ($file === null || ! $file->isUploaded()) {
            return;
        }

        $file->update(['scan_status' => StoredFile::SCAN_SCANNING]);

        if (! $storage->exists($file->storage_key)) {
            $file->update([
                'scan_status' => StoredFile::SCAN_ERROR,
                'scan_message' => 'Object missing from storage during virus scan.',
                'scanned_at' => now(),
            ]);

            return;
        }

        $content = $storage->get($file->storage_key);
        $result = $scanner->scan($content, $file->original_name);

        $file->update([
            'scan_status' => $result->status,
            'scan_engine' => $result->engine,
            'scan_message' => $result->message,
            'scanned_at' => now(),
        ]);

        if ($result->isInfected()) {
            $auditLogger->record(
                event: 'quarantined',
                auditable: $file,
                before: null,
                after: [
                    'scan_engine' => $result->engine,
                    'scan_message' => $result->message,
                ],
            );
        }
    }
}
