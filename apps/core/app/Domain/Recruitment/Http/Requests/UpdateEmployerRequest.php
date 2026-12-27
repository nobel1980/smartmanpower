<?php

namespace App\Domain\Recruitment\Http\Requests;

use App\Domain\Recruitment\Models\Employer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateEmployerRequest extends FormRequest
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
        $employer = $this->route('employer');
        $ignoreId = $employer instanceof Employer ? $employer->id : null;

        return [
            'employer_code' => [
                'sometimes',
                'string',
                'max:32',
                Rule::unique('employers', 'employer_code')
                    ->where('tenant_id', $tenantId)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'company_name' => ['sometimes', 'required', 'string', 'max:255'],
            'country' => ['sometimes', 'required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:100'],
            'industry' => ['nullable', 'string', 'max:120'],
            'license_number' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'contacts' => ['sometimes', 'array', 'max:20'],
            'contacts.*.name' => ['required_with:contacts', 'string', 'max:255'],
            'contacts.*.designation' => ['nullable', 'string', 'max:120'],
            'contacts.*.email' => ['nullable', 'email', 'max:255'],
            'contacts.*.phone' => ['nullable', 'string', 'max:32'],
            'contacts.*.whatsapp' => ['nullable', 'string', 'max:32'],
            'contacts.*.is_primary' => ['nullable', 'boolean'],
        ];
    }
}
