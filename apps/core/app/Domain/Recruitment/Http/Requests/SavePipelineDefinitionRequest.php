<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Domain\Recruitment\Support\PipelineRuleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SavePipelineDefinitionRequest extends FormRequest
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
        $validRoles = array_keys(RoleCatalog::rolePermissions());

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:64'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'stages' => ['required', 'array', 'min:2', 'max:30'],
            'stages.*.id' => ['nullable', 'uuid'],
            'stages.*.name' => ['required', 'string', 'max:120'],
            'stages.*.code' => ['required', 'string', 'max:64'],
            'stages.*.is_terminal' => ['nullable', 'boolean'],
            'stages.*.is_rejection' => ['nullable', 'boolean'],
            'stages.*.color' => ['nullable', 'string', 'max:24'],
            'transitions' => ['nullable', 'array', 'max:200'],
            'transitions.*.from_stage_code' => ['required_with:transitions', 'string', 'max:64'],
            'transitions.*.to_stage_code' => ['required_with:transitions', 'string', 'max:64'],
            'transitions.*.required_fields' => ['nullable', 'array'],
            'transitions.*.required_fields.*' => ['string', Rule::in(PipelineRuleCatalog::CANDIDATE_FIELDS)],
            'transitions.*.required_documents' => ['nullable', 'array'],
            'transitions.*.required_documents.*' => ['string', Rule::in(DocumentTypeCatalog::all())],
            'transitions.*.require_verified_documents' => ['nullable', 'boolean'],
            'transitions.*.allowed_roles' => ['nullable', 'array'],
            'transitions.*.allowed_roles.*' => ['string', Rule::in($validRoles)],
            'transitions.*.requires_note' => ['nullable', 'boolean'],
            'transitions.*.is_active' => ['nullable', 'boolean'],
            'transitions.*.auto_tasks' => ['nullable', 'array', 'max:10'],
            'transitions.*.auto_tasks.*.title' => ['required_with:transitions.*.auto_tasks', 'string', 'max:255'],
            'transitions.*.auto_tasks.*.category' => ['nullable', 'string', 'max:64'],
            'transitions.*.auto_tasks.*.due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'transitions.*.auto_tasks.*.assigned_role' => ['nullable', 'string', Rule::in($validRoles)],
        ];
    }
}
