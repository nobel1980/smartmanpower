<?php

namespace App\Domain\Recruitment\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

final class PipelineFunnelReportRequest extends FormRequest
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
        ];
    }
}
