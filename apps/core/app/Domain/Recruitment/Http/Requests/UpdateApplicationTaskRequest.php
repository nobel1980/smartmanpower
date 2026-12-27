<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Recruitment\Models\ApplicationTask;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateApplicationTaskRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(ApplicationTask::STATUSES)],
        ];
    }
}
