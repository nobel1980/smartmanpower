<?php

namespace App\Domain\Processing\Http\Requests;

use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveProcessingTransitionRulesRequest extends FormRequest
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
            'pipeline_definition_id' => [
                'required',
                'uuid',
                Rule::exists('pipeline_definitions', 'id')->where('tenant_id', $tenantId),
            ],
            'rules' => ['required', 'array', 'max:100'],
            'rules.*.task_type' => ['required', 'string', Rule::in(ProcessingTaskCatalog::TYPES)],
            'rules.*.trigger_status' => ['required', 'string', Rule::in(ProcessingTaskCatalog::STATUSES)],
            'rules.*.target_stage_id' => [
                'required',
                'uuid',
                Rule::exists('pipeline_stages', 'id')->where('tenant_id', $tenantId),
            ],
            'rules.*.is_active' => ['nullable', 'boolean'],
        ];
    }
}
