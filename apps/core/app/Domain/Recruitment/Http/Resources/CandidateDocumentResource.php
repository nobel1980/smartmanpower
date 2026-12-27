<?php

namespace App\Domain\Recruitment\Http\Resources;

use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

/**
 * Safe representation of a candidate document (never exposes raw document_number).
 *
 * @mixin CandidateDocument
 */
final class CandidateDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $file = $this->whenLoaded('file');
        $loadedFile = $this->relationLoaded('file') ? $this->file : null;
        $canDownload = $user instanceof User
            && $user->can('documents.view')
            && DocumentTypeCatalog::canUserAccess($user, $this->document_type)
            && $loadedFile !== null
            && $loadedFile->isUploaded()
            && $loadedFile->isScanClean();

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'candidate_id' => $this->candidate_id,
            'candidate' => $this->whenLoaded('candidate', function (): ?array {
                return $this->candidate !== null ? [
                    'id' => $this->candidate->id,
                    'candidate_code' => $this->candidate->candidate_code,
                    'full_name' => $this->candidate->full_name,
                ] : null;
            }),
            'document_type' => $this->document_type,
            'title' => $this->title,
            'document_number_last4' => $this->document_number_last4,
            'issued_at' => $this->issued_at?->toDateString(),
            'expires_at' => $this->expires_at?->toDateString(),
            'expiry_status' => $this->expiryStatus(),
            'verification_status' => $this->verification_status,
            'verified_by' => $this->verified_by,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'file' => $file instanceof MissingValue ? null : ($loadedFile !== null ? [
                'id' => $loadedFile->id,
                'original_name' => $loadedFile->original_name,
                'mime_type' => $loadedFile->mime_type,
                'size_bytes' => $loadedFile->size_bytes,
                'upload_status' => $loadedFile->upload_status,
                'scan_status' => $loadedFile->scan_status,
                'scanned_at' => $loadedFile->scanned_at?->toIso8601String(),
            ] : null),
            'can_download' => $canDownload,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
