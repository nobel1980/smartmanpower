<?php

namespace App\Domain\Processing\Http\Requests;

use App\Domain\Processing\Support\ProcessingTaskCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProcessingTasksRequest extends FormRequest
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
            'application_id' => ['nullable', 'uuid'],
            'task_type' => ['nullable', 'string', Rule::in(ProcessingTaskCatalog::TYPES)],
            'status' => ['nullable', 'string', Rule::in(ProcessingTaskCatalog::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
