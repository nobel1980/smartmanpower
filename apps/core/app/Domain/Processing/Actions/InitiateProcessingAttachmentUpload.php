<?php

namespace App\Domain\Processing\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Models\ProcessingTaskAttachment;
use App\Models\User;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InitiateProcessingAttachmentUpload
{
    public function __construct(private readonly DocumentStorage $storage) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{attachment: ProcessingTaskAttachment, upload: array{url: string, headers: array<string, string>, expires_at: string}}
     */
    public function execute(ProcessingTask $task, array $data, ?User $actor = null): array
    {
        $fileId = (string) Str::uuid();
        $tenantId = $task->tenant_id;
        $storageKey = $this->storage->generateKey($tenantId, $fileId, 'processing');
        $diskName = (string) config('documents.disk', 's3');
        $mimeType = (string) $data['mime_type'];
        $ttlMinutes = (int) config('documents.presign_ttl_minutes', 15);

        /** @var ProcessingTaskAttachment $attachment */
        $attachment = DB::transaction(function () use ($task, $data, $fileId, $tenantId, $storageKey, $diskName, $mimeType, $actor): ProcessingTaskAttachment {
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

            /** @var ProcessingTaskAttachment $record */
            $record = ProcessingTaskAttachment::query()->create([
                'tenant_id' => $tenantId,
                'processing_task_id' => $task->id,
                'file_id' => $file->id,
                'label' => isset($data['label']) && is_string($data['label']) && trim($data['label']) !== ''
                    ? trim($data['label'])
                    : null,
                'created_by' => $actor?->id,
            ]);

            $record->setRelation('file', $file);

            return $record;
        });

        $upload = $this->storage->presignUpload($storageKey, $mimeType, $ttlMinutes);

        return [
            'attachment' => $attachment,
            'upload' => $upload,
        ];
    }
}
