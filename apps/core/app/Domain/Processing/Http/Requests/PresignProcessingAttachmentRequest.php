<?php

namespace App\Domain\Processing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PresignProcessingAttachmentRequest extends FormRequest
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
            'label' => ['nullable', 'string', 'max:150'],
            'original_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', Rule::in($allowedMimes)],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:'.$maxBytes],
        ];
    }
}
