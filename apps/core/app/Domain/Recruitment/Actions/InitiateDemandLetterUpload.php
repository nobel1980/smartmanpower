<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Recruitment\Models\Demand;
use App\Models\User;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InitiateDemandLetterUpload
{
    public function __construct(private readonly DocumentStorage $storage) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{demand: Demand, upload: array{url: string, headers: array<string, string>, expires_at: string}}
     */
    public function execute(Demand $demand, array $data, ?User $actor = null): array
    {
        $fileId = (string) Str::uuid();
        $tenantId = $demand->tenant_id;
        $storageKey = $this->storage->generateKey($tenantId, $fileId, 'demands');
        $diskName = (string) config('documents.disk', 's3');
        $mimeType = (string) $data['mime_type'];
        $ttlMinutes = (int) config('documents.presign_ttl_minutes', 15);

        $previousFile = $demand->demandLetterFile;

        $updatedDemand = DB::transaction(function () use ($demand, $data, $fileId, $tenantId, $storageKey, $diskName, $mimeType, $actor): Demand {
            $file = new StoredFile([
                'tenant_id' => $tenantId,
                'disk' => $diskName,
                'storage_key' => $storageKey,
                'original_name' => basename((string) $data['original_name']),
                'mime_type' => $mimeType,
                'size_bytes' => (int) $data['size_bytes'],
                'upload_status' => StoredFile::UPLOAD_PENDING,
                'scan_status' => StoredFile::SCAN_PENDING,
                'uploaded_by' => $actor?->id,
            ]);
            $file->id = $fileId;
            $file->save();

            $demand->update(['demand_letter_file_id' => $file->id]);

            return $demand->load(['employer.contacts', 'branch', 'positions', 'demandLetterFile']);
        });

        if ($previousFile !== null) {
            $previousFile->delete();
            $this->storage->delete($previousFile->storage_key);
        }

        $upload = $this->storage->presignUpload($storageKey, $mimeType, $ttlMinutes);

        return [
            'demand' => $updatedDemand,
            'upload' => $upload,
        ];
    }
}
