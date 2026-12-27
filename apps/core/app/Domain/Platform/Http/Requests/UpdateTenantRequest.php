<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTenantRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in([Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED])],
            'plan_code' => [
                'sometimes',
                'required',
                'string',
                Rule::exists('plans', 'code')->where('is_active', true),
            ],
        ];
    }
}
