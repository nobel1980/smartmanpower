<?php

namespace App\Domain\Processing\Http\Requests;

use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProcessingTaskRequest extends FormRequest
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
            'application_id' => [
                'required',
                'uuid',
                Rule::exists('applications', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'task_type' => ['required', 'string', Rule::in(ProcessingTaskCatalog::TYPES)],
            'status' => ['nullable', 'string', Rule::in(ProcessingTaskCatalog::STATUSES)],
            'title' => ['nullable', 'string', 'max:255'],
            'scheduled_at' => ['nullable', 'date'],
            'submitted_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'medical_result' => ['nullable', 'string', 'max:1000'],
            'metadata' => ['nullable', 'array'],
            'auto_transition_stage_id' => [
                'nullable',
                'uuid',
                Rule::exists('pipeline_stages', 'id')->where('tenant_id', $tenantId),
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
