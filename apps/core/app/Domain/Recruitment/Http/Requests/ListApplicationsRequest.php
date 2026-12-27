<?php

namespace App\Domain\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListApplicationsRequest extends FormRequest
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
            'pipeline_definition_id' => ['nullable', 'uuid'],
            'demand_id' => ['nullable', 'uuid'],
            'demand_position_id' => ['nullable', 'uuid'],
            'candidate_id' => ['nullable', 'uuid'],
            'current_stage_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
