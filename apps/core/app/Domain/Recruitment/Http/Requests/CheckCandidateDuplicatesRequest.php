<?php

namespace App\Domain\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CheckCandidateDuplicatesRequest extends FormRequest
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
            'passport_no' => ['sometimes', 'nullable', 'string', 'max:32'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'ignore_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
