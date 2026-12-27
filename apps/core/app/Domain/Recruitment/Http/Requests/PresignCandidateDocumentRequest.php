<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PresignCandidateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var list<string> $allowedMimes */
        $allowedMimes = config('documents.allowed_mime_types', [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
        ]);
        $maxBytes = (int) config('documents.max_size_bytes', 15 * 1024 * 1024);

        return [
            'document_type' => ['required', 'string', Rule::in(DocumentTypeCatalog::all())],
            'title' => ['nullable', 'string', 'max:255'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'original_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', Rule::in($allowedMimes)],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:'.$maxBytes],
            'issued_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
        ];
    }
}
