<?php

namespace App\Domain\Recruitment\Http\Requests\Reports;

use App\Domain\Recruitment\Models\Demand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DemandFillRateReportRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in(Demand::STATUSES)],
            'destination_country' => ['nullable', 'string', 'max:80'],
            'employer_id' => ['nullable', 'uuid'],
        ];
    }
}
