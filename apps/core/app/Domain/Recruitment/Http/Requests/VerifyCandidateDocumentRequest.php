<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Recruitment\Models\CandidateDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VerifyCandidateDocumentRequest extends FormRequest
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
        return [
            'status' => ['required', 'string', Rule::in([
                CandidateDocument::STATUS_VERIFIED,
                CandidateDocument::STATUS_REJECTED,
            ])],
            'rejection_reason' => [
                'nullable',
                'string',
                'max:1000',
                'required_if:status,'.CandidateDocument::STATUS_REJECTED,
            ],
        ];
    }
}
