<?php

namespace App\Domain\Platform\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class OnboardAgencyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:64',
                'alpha_dash',
                Rule::notIn(config('tenancy.reserved_subdomains', [])),
                Rule::unique('tenants', 'slug'),
            ],
            'plan_code' => [
                'required',
                'string',
                Rule::exists('plans', 'code')->where('is_active', true),
            ],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
            'admin_password' => ['required', 'string', Password::defaults()],
            'hq_branch_name' => ['nullable', 'string', 'max:255'],
            'hq_branch_code' => ['nullable', 'string', 'max:32'],
            'hq_branch_city' => ['nullable', 'string', 'max:255'],
        ];
    }
}
