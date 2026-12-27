<?php

namespace App\Domain\Recruitment\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

final class RecruiterPerformanceReportRequest extends FormRequest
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
        ];
    }
}
