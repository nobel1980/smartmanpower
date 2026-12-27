<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCandidateRequest extends FormRequest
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
            'candidate_code' => [
                'sometimes',
                'nullable',
                'string',
                'max:32',
                Rule::unique('candidates', 'candidate_code')->where('tenant_id', $tenantId),
            ],
            'branch_id' => [
                'sometimes',
                'nullable',
                'uuid',
                Rule::exists('branches', 'id')->where('tenant_id', $tenantId),
            ],
            'sub_agent_id' => [
                'sometimes',
                'nullable',
                'uuid',
                Rule::exists('sub_agents', 'id')->where('tenant_id', $tenantId),
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'father_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'mother_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'date_of_birth' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other'])],
            'marital_status' => ['sometimes', 'nullable', 'string', 'max:24'],
            'nationality' => ['sometimes', 'string', 'max:64'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:32'],
            'education_level' => ['sometimes', 'nullable', 'string', 'max:64'],
            'primary_trade' => ['sometimes', 'nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
            'alternate_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string'],
            'passport_no' => ['sometimes', 'nullable', 'string', 'max:32'],
            'passport_expiry_date' => ['sometimes', 'nullable', 'date'],
            'national_id' => ['sometimes', 'nullable', 'string', 'max:32'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'allow_duplicate_phone' => ['sometimes', 'boolean'],
            'skills' => ['sometimes', 'array'],
            'skills.*.name' => ['required', 'string', 'max:120'],
            'skills.*.level' => ['sometimes', 'nullable', Rule::in(['beginner', 'intermediate', 'expert'])],
            'skills.*.years_of_experience' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'experiences' => ['sometimes', 'array'],
            'experiences.*.job_title' => ['required', 'string', 'max:150'],
            'experiences.*.employer_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'experiences.*.country' => ['sometimes', 'nullable', 'string', 'max:80'],
            'experiences.*.start_date' => ['sometimes', 'nullable', 'date'],
            'experiences.*.end_date' => ['sometimes', 'nullable', 'date'],
            'experiences.*.description' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
