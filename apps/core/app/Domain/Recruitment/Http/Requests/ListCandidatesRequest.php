<?php

namespace App\Domain\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListCandidatesRequest extends FormRequest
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
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'branch_id' => ['sometimes', 'nullable', 'uuid'],
            'sub_agent_id' => ['sometimes', 'nullable', 'uuid'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other'])],
            'primary_trade' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(['newest', 'oldest', 'name_asc', 'name_desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
