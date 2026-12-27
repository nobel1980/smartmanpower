<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Models\User;
use App\Support\Crypto\BlindIndexer;
use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InitiateDocumentUpload
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly BlindIndexer $indexer,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{document: CandidateDocument, upload: array{url: string, headers: array<string, string>, expires_at: string}}
     */
    public function execute(Candidate $candidate, array $data, ?User $actor = null): array
    {
        $fileId = (string) Str::uuid();
        $tenantId = $candidate->tenant_id;
        $storageKey = $this->storage->generateKey($tenantId, $fileId);
        $diskName = (string) config('documents.disk', 's3');
        $mimeType = (string) $data['mime_type'];
        $ttlMinutes = (int) config('documents.presign_ttl_minutes', 15);

        $documentNumber = isset($data['document_number']) && is_string($data['document_number']) && trim($data['document_number']) !== ''
            ? trim($data['document_number'])
            : null;

        /** @var CandidateDocument $document */
        $document = DB::transaction(function () use ($candidate, $data, $fileId, $tenantId, $storageKey, $diskName, $mimeType, $documentNumber, $actor): CandidateDocument {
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

            /** @var CandidateDocument $doc */
            $doc = CandidateDocument::query()->create([
                'tenant_id' => $tenantId,
                'candidate_id' => $candidate->id,
                'file_id' => $file->id,
                'document_type' => (string) $data['document_type'],
                'title' => isset($data['title']) && is_string($data['title']) && trim($data['title']) !== '' ? trim($data['title']) : null,
                'document_number_encrypted' => $documentNumber,
                'document_number_last4' => $documentNumber !== null ? $this->indexer->last4($documentNumber) : null,
                'issued_at' => $data['issued_at'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
                'verification_status' => CandidateDocument::STATUS_PENDING,
                'created_by' => $actor?->id,
            ]);

            $doc->setRelation('file', $file);

            return $doc;
        });

        $upload = $this->storage->presignUpload($storageKey, $mimeType, $ttlMinutes);

        return [
            'document' => $document,
            'upload' => $upload,
        ];
    }
}
