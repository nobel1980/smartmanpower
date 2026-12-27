<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreApplicationRequest extends FormRequest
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

        return [
            'candidate_id' => [
                'required',
                'uuid',
                Rule::exists('candidates', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'demand_id' => [
                'required',
                'uuid',
                Rule::exists('demands', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'demand_position_id' => [
                'required',
                'uuid',
                Rule::exists('demand_positions', 'id')->where('tenant_id', $tenantId),
            ],
            'pipeline_definition_id' => [
                'nullable',
                'uuid',
                Rule::exists('pipeline_definitions', 'id')->where('tenant_id', $tenantId),
            ],
            'branch_id' => [
                'nullable',
                'uuid',
                Rule::exists('branches', 'id')->where('tenant_id', $tenantId),
            ],
            'assigned_to' => [
                'nullable',
                'uuid',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
