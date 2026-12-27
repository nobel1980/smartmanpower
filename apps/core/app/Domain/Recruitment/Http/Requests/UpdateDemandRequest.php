<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Recruitment\Models\Demand;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateDemandRequest extends FormRequest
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
        $tenantId = app(TenantContext::class)->id();
        $demand = $this->route('demand');
        $ignoreId = $demand instanceof Demand ? $demand->id : null;

        return [
            'demand_code' => [
                'sometimes',
                'string',
                'max:32',
                Rule::unique('demands', 'demand_code')
                    ->where('tenant_id', $tenantId)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'employer_id' => [
                'sometimes',
                'required',
                'uuid',
                Rule::exists('employers', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'branch_id' => [
                'nullable',
                'uuid',
                Rule::exists('branches', 'id')->where('tenant_id', $tenantId),
            ],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'destination_country' => ['sometimes', 'required', 'string', 'max:80'],
            'status' => ['sometimes', 'string', Rule::in(Demand::STATUSES)],
            'deadline' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'positions' => ['sometimes', 'array', 'min:1', 'max:50'],
            'positions.*.trade' => ['required_with:positions', 'string', 'max:120'],
            'positions.*.quantity' => ['required_with:positions', 'integer', 'min:1', 'max:100000'],
            'positions.*.filled_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'positions.*.salary_amount' => ['required_with:positions', 'numeric', 'min:0', 'max:999999999999'],
            'positions.*.salary_currency' => ['required_with:positions', 'string', 'size:3', 'alpha'],
            'positions.*.gender_requirement' => ['nullable', 'string', Rule::in(['any', 'male', 'female'])],
            'positions.*.min_age' => ['nullable', 'integer', 'min:18', 'max:65'],
            'positions.*.max_age' => ['nullable', 'integer', 'min:18', 'max:70'],
            'positions.*.min_experience_years' => ['nullable', 'integer', 'min:0', 'max:50'],
            'positions.*.education_requirement' => ['nullable', 'string', 'max:100'],
            'positions.*.food_provided' => ['nullable', 'boolean'],
            'positions.*.accommodation_provided' => ['nullable', 'boolean'],
            'positions.*.overtime_provided' => ['nullable', 'boolean'],
            'positions.*.deadline' => ['nullable', 'date'],
            'positions.*.requirements_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
