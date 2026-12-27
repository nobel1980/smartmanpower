<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Recruitment\Models\Demand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListDemandsRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:120'],
            'employer_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::in(Demand::STATUSES)],
            'destination_country' => ['nullable', 'string', 'max:80'],
            'trade' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
